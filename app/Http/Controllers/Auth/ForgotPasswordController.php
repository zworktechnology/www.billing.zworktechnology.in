<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OtpPurpose;
use App\Enums\OtpResult;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\PendingStep;
use App\Services\Auth\UserSessions;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpThrottledException;
use App\Services\WhatsApp\WhatsAppDeliveryException;
use App\Support\Phone;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Forgot password over WhatsApp:
 *   1. username / email / mobile  →  code to the registered WhatsApp number
 *   2. code                       →  session marked verified (10 min)
 *   3. new password               →  saved; every session for the user is revoked
 *
 * Responses never reveal whether an account exists.
 */
class ForgotPasswordController extends Controller
{
    private const GENERIC_SENT = 'If those details match an account, we sent a 4-character code to its registered WhatsApp number.';

    public function __construct(
        private readonly OtpService $otp,
        private readonly AuthLogger $log,
        private readonly UserSessions $sessions,
    ) {}

    public function showRequestForm(): View
    {
        return view('auth.passwords.request');
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:255']]);

        $user = $this->findUser($data['login']);

        $request->session()->regenerate();
        $pending = PendingStep::passwordReset($request->session());
        $pending->start($user);

        if ($user) {
            try {
                $this->otp->send($user, OtpPurpose::PasswordReset, ip: $request->ip());
            } catch (OtpThrottledException) {
                // A code was sent moments ago — same generic answer.
            } catch (WhatsAppDeliveryException) {
                $pending->clear();

                return back()->withInput()->with('danger', 'We could not send a WhatsApp code right now. Please try again shortly.');
            }
        }

        return redirect()->route('password.verify')->with('success', self::GENERIC_SENT);
    }

    public function showVerifyForm(Request $request): View|RedirectResponse
    {
        $pending = PendingStep::passwordReset($request->session());

        if (! $pending->active()) {
            return $this->expired();
        }

        $user = $pending->user();

        return view('auth.otp', [
            'title' => 'Reset your password',
            'subtitle' => 'Enter the 4-character code sent to the WhatsApp number registered on your account.',
            'destination' => null,
            'action' => route('password.verify.submit'),
            'resendAction' => route('password.resend'),
            'cancelAction' => route('password.cancel'),
            'resendIn' => $user ? $this->otp->secondsUntilResend($user, OtpPurpose::PasswordReset) : 0,
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);

        $pending = PendingStep::passwordReset($request->session());

        if (! $pending->active()) {
            return $this->expired();
        }

        $user = $pending->user();

        // Unknown account: behave exactly like a wrong code, including the lock-out.
        $result = $user
            ? $this->otp->verify($user, OtpPurpose::PasswordReset, $request->input('code'))
            : (($pending->get('misses') + 1) >= config('otp.max_attempts') ? OtpResult::Locked : OtpResult::Invalid);

        if ($result !== OtpResult::Valid) {
            $pending->set('misses', $pending->get('misses') + 1);

            if ($result === OtpResult::Locked) {
                $pending->clear();

                return redirect()->route('password.request')->with('danger', $result->message());
            }

            return back()->withErrors(['code' => $result->message()]);
        }

        $request->session()->regenerate();
        $pending->set('verified', true);
        $pending->set('expires_at', now()->addMinutes(config('otp.pending_ttl'))->getTimestamp());

        return redirect()->route('password.reset');
    }

    public function resendCode(Request $request): RedirectResponse
    {
        $pending = PendingStep::passwordReset($request->session());

        if (! $pending->active()) {
            return $this->expired();
        }

        if ($user = $pending->user()) {
            try {
                $this->otp->send($user, OtpPurpose::PasswordReset, ip: $request->ip());
            } catch (OtpThrottledException $e) {
                return back()->with('warning', $e->getMessage());
            } catch (WhatsAppDeliveryException) {
                return back()->with('danger', 'We could not send a WhatsApp code right now. Please try again shortly.');
            }
        }

        return back()->with('success', self::GENERIC_SENT);
    }

    public function showResetForm(Request $request): View|RedirectResponse
    {
        $pending = PendingStep::passwordReset($request->session());

        if (! $pending->active() || ! $pending->get('verified') || ! $pending->user()) {
            return $this->expired();
        }

        return view('auth.passwords.reset');
    }

    public function reset(Request $request): RedirectResponse
    {
        $pending = PendingStep::passwordReset($request->session());

        if (! $pending->active() || ! $pending->get('verified') || ! ($user = $pending->user())) {
            return $this->expired();
        }

        $request->validate([
            'password' => ['required', 'confirmed', Password::defaults(), $this->notCurrentPassword($user)],
        ]);

        $user->forceFill([
            'password' => $request->input('password'),
            'password_changed_at' => now(),
            'force_password_change' => false,
        ])->save();

        $this->sessions->revoke($user);
        $this->otp->invalidate($user, OtpPurpose::PasswordReset);
        $this->otp->invalidate($user, OtpPurpose::Login);
        $this->otp->invalidate($user, OtpPurpose::LoginEmail);
        $this->log->record('password.reset', $user);

        $pending->clear();
        $request->session()->regenerate();

        return redirect()->route('login')->with('success', 'Your password has been reset. Please sign in with your new password.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        PendingStep::passwordReset($request->session())->clear();

        return redirect()->route('login');
    }

    private function findUser(string $login): ?User
    {
        $login = trim($login);
        $digits = preg_replace('/\D+/', '', $login);

        $query = User::query()->canSignIn();

        return match (true) {
            filter_var($login, FILTER_VALIDATE_EMAIL) !== false => $query->where('email', $login)->first(),
            (bool) preg_match(Phone::LOCAL_PATTERN, $digits) && $digits === $login => $query->where('mobile', $digits)->first(),
            default => $query->where('username', $login)->first(),
        };
    }

    private function notCurrentPassword(User $user): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($user) {
            if (is_string($value) && Hash::check($value, $user->password)) {
                $fail('Choose a password you have not used for this account.');
            }
        };
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('password.request')->with('warning', 'That reset session expired. Please start again.');
    }
}
