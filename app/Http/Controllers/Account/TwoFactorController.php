<?php

namespace App\Http\Controllers\Account;

use App\Enums\SignInMethod;
use App\Http\Controllers\Controller;
use App\Services\Auth\Authenticator;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\PendingStep;
use App\Services\Auth\RecoveryCodes;
use App\Services\Otp\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Settings → Two-factor authentication. Two-factor itself cannot be switched
 * off: at least one method always stays on. Anything that changes or reveals a
 * factor needs the current password.
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly Authenticator $authenticator,
        private readonly RecoveryCodes $recovery,
        private readonly AuthLogger $log,
    ) {}

    /** Make a secret and show its QR code. An existing app keeps working until the new one is confirmed. */
    public function startApp(Request $request): RedirectResponse
    {
        if (! $this->passwordOk($request)) {
            return $this->wrongPassword();
        }

        PendingStep::authenticatorSetup($request->session())->start($request->user(), [
            'secret' => Crypt::encryptString($this->authenticator->newSecret()),
        ]);

        return $this->back();
    }

    public function confirmApp(Request $request): RedirectResponse
    {
        $request->validateWithBag('authenticator', ['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the 6-digit code from your app.']);

        $user = $request->user();
        $pending = PendingStep::authenticatorSetup($request->session());

        if (! $pending->active() || (int) $pending->get('user_id') !== $user->id) {
            return $this->back()->with('warning', 'That setup expired. Please start again.');
        }

        if (! $this->authenticator->enable($user, Crypt::decryptString($pending->get('secret')), $request->input('code'))) {
            return $this->back()->withErrors(['code' => 'That code is not correct. Check the time on your phone and enter the newest code.'], 'authenticator');
        }

        $pending->clear();

        if (! $user->recovery_codes) {
            $this->recovery->regenerate($user);

            return $this->back()->with('show_recovery_codes', true)
                ->with('success', 'Authenticator app is on. Save your recovery codes in case you lose your phone.');
        }

        return $this->back()->with('success', 'Authenticator app is on.');
    }

    public function cancelApp(Request $request): RedirectResponse
    {
        PendingStep::authenticatorSetup($request->session())->clear();

        return $this->back();
    }

    public function removeApp(Request $request): RedirectResponse
    {
        if (! $this->passwordOk($request)) {
            return $this->wrongPassword();
        }

        $user = $request->user();

        if ($this->isOnlyMethod($user, SignInMethod::App)) {
            return $this->keepOne();
        }

        $this->authenticator->disable($user);

        return $this->back()->with('success', 'Authenticator app removed.');
    }

    public function main(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'method' => ['required', Rule::in(array_map(fn ($m) => $m->value, SignInMethod::availableTo($user)))],
        ]);

        $method = SignInMethod::from($data['method']);
        $user->forceFill(['two_factor_main' => $method->value])->save();
        $this->log->record('two_factor.main', $user, ['method' => $method->label()]);

        return $this->back()->with('success', $method->label().' is now your main method.');
    }

    /** Turn WhatsApp or email codes on or off. */
    public function toggle(Request $request, OtpService $otp, string $method): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);

        if (! $this->passwordOk($request)) {
            return $this->wrongPassword();
        }

        $user = $request->user();
        $method = SignInMethod::from($method);
        $on = (bool) $data['on'];

        if (! $on && $this->isOnlyMethod($user, $method)) {
            return $this->keepOne();
        }

        $off = array_values(array_diff($user->two_factor_off ?? [], [$method->value]));
        $user->forceFill(['two_factor_off' => $on ? $off : [...$off, $method->value]])->save();

        if (! $on) {
            $otp->invalidate($user, $method->purpose());
        }

        $this->log->record($on ? 'two_factor.on' : 'two_factor.off', $user, ['method' => $method->label()]);

        return $this->back()->with('success', $method->label().' codes are '.($on ? 'on.' : 'off.'));
    }

    public function viewRecovery(Request $request): RedirectResponse
    {
        return $this->passwordOk($request) ? $this->back()->with('show_recovery_codes', true) : $this->wrongPassword();
    }

    public function newRecovery(Request $request): RedirectResponse
    {
        if (! $this->passwordOk($request)) {
            return $this->wrongPassword();
        }

        $this->recovery->regenerate($request->user());

        return $this->back()->with('show_recovery_codes', true)
            ->with('success', 'New recovery codes made. Any older ones no longer work.');
    }

    private function isOnlyMethod($user, SignInMethod $method): bool
    {
        return array_filter(SignInMethod::availableTo($user), fn ($m) => $m !== $method) === [];
    }

    private function passwordOk(Request $request): bool
    {
        $password = $request->input('current_password');

        return is_string($password) && Hash::check($password, $request->user()->password);
    }

    private function wrongPassword(): RedirectResponse
    {
        return $this->back()->with('danger', 'Your current password is incorrect. Nothing was changed.');
    }

    private function keepOne(): RedirectResponse
    {
        return $this->back()->with('warning', 'This is your only sign-in method. Turn on another one first.');
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('account.security').'#two-factor');
    }
}
