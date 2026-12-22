<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OtpResult;
use App\Enums\SignInMethod;
use App\Http\Controllers\Account\ContactController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\Authenticator;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\PendingStep;
use App\Services\Auth\RecoveryCodes;
use App\Services\Auth\TrustedDevices;
use App\Services\Otp\OtpDeliveryException;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpThrottledException;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Step 1: username/email + password. Step 2: a code from WhatsApp, email
 * or the user's authenticator app (their choice), or a recovery code.
 * The user is NOT authenticated until step 2 succeeds.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly AuthLogger $log,
        private readonly TrustedDevices $trusted,
        private readonly Authenticator $authenticator,
        private readonly RecoveryCodes $recovery,
    ) {}

    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($field, trim($data['login']))->first();

        // Hash even when the account doesn't exist, so response time doesn't reveal it.
        static $dummyHash;
        $dummyHash ??= Hash::make('timing-equaliser');
        $passwordOk = Hash::check($data['password'], $user?->password ?? $dummyHash);

        if (! $user || ! $passwordOk) {
            $this->log->record('login.failed', $user, ['login' => mb_substr($data['login'], 0, 100)]);

            return $this->failed('These credentials do not match our records.');
        }

        if (! $user->canSignIn()) {
            $this->log->record('login.blocked', $user);

            return $this->failed('This account is inactive. Contact your administrator.');
        }

        // Remembered browser: the password was right, skip the code.
        if ($this->trusted->check($user)) {
            return $this->completeLogin($request, $user, ['via' => 'remembered_device']);
        }

        $request->session()->regenerate();
        PendingStep::login($request->session())->start($user, ['sent' => []]);

        return $this->useMethod($request, $user, SignInMethod::defaultFor($user));
    }

    /** "Get the code another way" on the code page. */
    public function chooseMethod(Request $request): RedirectResponse
    {
        $pending = PendingStep::login($request->session());

        if (! $pending->active() || ! ($user = $pending->user())) {
            return $this->pendingExpired();
        }

        $data = $request->validate([
            'method' => ['required', Rule::in(array_map(fn ($m) => $m->value, SignInMethod::choicesFor($user)))],
        ]);

        return $this->useMethod($request, $user, SignInMethod::from($data['method']));
    }

    public function showOtpForm(Request $request): View|RedirectResponse
    {
        $pending = PendingStep::login($request->session());

        if (! $pending->active() || ! ($user = $pending->user())) {
            return $this->pendingExpired();
        }

        $method = $this->method($pending, $user);
        $sent = ! $method->purpose() || in_array($method->value, $pending->get('sent', []), true);

        return view('auth.otp', [
            'title' => 'Verify it\'s you',
            'subtitle' => match (true) {
                $method === SignInMethod::App => 'Enter the 6-digit code shown in your authenticator app for '.config('otp.app_issuer').'.',
                $method === SignInMethod::Recovery => 'Enter one of the recovery codes you saved. Each code works once.',
                ! $sent => 'Choose how you want to get your code.',
                $method === SignInMethod::Email => 'Enter the 4-character code we emailed to',
                default => 'Enter the 4-character code we sent on WhatsApp to',
            },
            'destination' => match (true) {
                ! $method->purpose() || ! $sent => null,
                $method === SignInMethod::Email => ContactController::mask('email', $user->email),
                default => Phone::mask($user->mobile),
            },
            'method' => $method,
            'methods' => SignInMethod::availableTo($user),
            'hasRecovery' => (bool) $user->recovery_codes,
            'sent' => $sent,
            'action' => route('login.otp.verify'),
            'resendAction' => $method->purpose() ? route('login.otp.resend') : null,
            'cancelAction' => route('login.cancel'),
            'resendIn' => $method->purpose() ? $this->otp->secondsUntilResend($user, $method->purpose()) : 0,
            'rememberDays' => $method === SignInMethod::Recovery ? null : $this->trusted->days(),
        ]);
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);

        $pending = PendingStep::login($request->session());

        if (! $pending->active() || ! ($user = $pending->user())) {
            return $this->pendingExpired();
        }

        $method = $this->method($pending, $user);

        $result = match ($method) {
            SignInMethod::App => $this->authenticator->verify($user, $request->input('code')),
            SignInMethod::Recovery => $this->recovery->verify($user, $request->input('code')),
            default => $this->otp->verify($user, $method->purpose(), $request->input('code')),
        };

        if ($result !== OtpResult::Valid) {
            if ($result === OtpResult::Locked) {
                $this->burnCodes($user);
                $pending->clear();

                return redirect()->route('login')->with('danger', ! $method->purpose()
                    ? 'Too many wrong codes. Sign in again and use another method, or wait '.config('otp.app_lock_minutes').' minutes.'
                    : $result->message().' Please sign in again.');
            }

            return back()->withErrors(['code' => $method === SignInMethod::App
                ? 'That code is not correct. Wait for the next code in your app and try again.'
                : $result->message()]);
        }

        // Codes sent by the other methods must not stay usable.
        $this->burnCodes($user);
        $pending->clear();

        // A recovery code means the phone may be lost: don't trust the browser on the strength of it.
        $remember = $request->boolean('remember_device') && $method !== SignInMethod::Recovery;

        if ($remember) {
            $this->trusted->remember($user);
        }

        $response = $this->completeLogin($request, $user, ['via' => $method->value] + ($remember ? ['remembered' => true] : []));

        return $method === SignInMethod::Recovery
            ? $response->with('warning', 'You used a recovery code. '.count($user->recovery_codes).' left.')
            : $response;
    }

    private function completeLogin(Request $request, User $user, array $context = []): RedirectResponse
    {
        Auth::login($user);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->saveQuietly();
        $this->log->record('login.success', $user, $context);

        return redirect()->intended(route('home'));
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        $pending = PendingStep::login($request->session());

        if (! $pending->active() || ! ($user = $pending->user())) {
            return $this->pendingExpired();
        }

        return $this->useMethod($request, $user, $this->method($pending, $user), again: true);
    }

    public function cancel(Request $request): RedirectResponse
    {
        if ($user = PendingStep::login($request->session())->user()) {
            $this->burnCodes($user);
        }

        PendingStep::login($request->session())->clear();

        return redirect()->route('login');
    }

    /** Make this the current method and, if it is one we send, send the code. */
    private function useMethod(Request $request, User $user, SignInMethod $method, bool $again = false): RedirectResponse
    {
        $pending = PendingStep::login($request->session());
        $pending->set('method', $method->value);
        $page = redirect()->route('login.otp');

        if (! $method->purpose()) {
            return $page;
        }

        $place = $method === SignInMethod::Email ? 'email' : 'WhatsApp';

        try {
            $this->otp->send($user, $method->purpose(), ip: $request->ip());
        } catch (OtpThrottledException $e) {
            // A code is already on its way; let them use it.
            $this->markSent($pending, $method);

            return $page->with('warning', $e->getMessage());
        } catch (OtpDeliveryException) {
            return $page->with('danger', "We could not send your {$place} code right now. Try again, or get your code another way.");
        }

        $this->markSent($pending, $method);

        return $page->with('success', $again ? "A new code is on its way to your {$place}." : "We sent a 4-character code to your {$place}.");
    }

    private function method(PendingStep $pending, User $user): SignInMethod
    {
        $method = SignInMethod::tryFrom((string) $pending->get('method'));

        // A method could have been turned off in another browser meanwhile.
        return $method && in_array($method, SignInMethod::choicesFor($user), true) ? $method : SignInMethod::defaultFor($user);
    }

    private function markSent(PendingStep $pending, SignInMethod $method): void
    {
        $pending->set('sent', array_values(array_unique([...$pending->get('sent', []), $method->value])));
    }

    private function burnCodes(User $user): void
    {
        foreach (SignInMethod::cases() as $method) {
            if ($method->purpose()) {
                $this->otp->invalidate($user, $method->purpose());
            }
        }
    }

    private function pendingExpired(): RedirectResponse
    {
        return redirect()->route('login')->with('warning', 'Your sign-in session expired. Please sign in again.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->log->record('logout', $request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out.');
    }

    private function failed(string $message): RedirectResponse
    {
        return back()->withInput(request()->only('login'))->withErrors(['login' => $message]);
    }
}
