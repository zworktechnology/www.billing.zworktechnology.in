<?php

namespace App\Http\Controllers\Account;

use App\Enums\OtpPurpose;
use App\Enums\OtpResult;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthLogger;
use App\Services\Auth\PendingStep;
use App\Services\Auth\TrustedDevices;
use App\Services\Otp\OtpDeliveryException;
use App\Services\Otp\OtpService;
use App\Services\Otp\OtpThrottledException;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Changing the email address or the WhatsApp number needs two codes:
 * one sent to the CURRENT contact (proves the account owner agrees) and one
 * sent to the NEW contact (proves the user really holds it). Each side is
 * verified on its own, so one correct code is not lost when the other is wrong.
 */
class ContactController extends Controller
{
    public const TYPES = ['email', 'mobile'];

    public function __construct(
        private readonly OtpService $otp,
        private readonly AuthLogger $log,
    ) {}

    /** @return array{current: OtpPurpose, new: OtpPurpose} */
    public static function purposes(string $type): array
    {
        return $type === 'email'
            ? ['current' => OtpPurpose::EmailChangeCurrent, 'new' => OtpPurpose::EmailChange]
            : ['current' => OtpPurpose::MobileChangeCurrent, 'new' => OtpPurpose::MobileChange];
    }

    public static function mask(string $type, string $value): string
    {
        if ($type === 'mobile') {
            return Phone::mask($value);
        }

        [$local, $domain] = array_pad(explode('@', $value, 2), 2, '');

        return Str::substr($local, 0, 2).str_repeat('•', max(2, Str::length($local) - 2)).'@'.$domain;
    }

    public function request(Request $request, string $type): RedirectResponse
    {
        $user = $request->user();
        $value = $this->validateNewValue($request, $user, $type);

        // Only one change at a time: starting again burns any earlier codes.
        $this->abandon($request);

        $pending = PendingStep::contactChange($request->session());
        $pending->start($user, ['type' => $type, 'value' => $value, 'current_ok' => false, 'new_ok' => false]);

        $purposes = self::purposes($type);

        try {
            $this->otp->send($user, $purposes['current'], null, $request->ip());
            $this->otp->send($user, $purposes['new'], $value, $request->ip());
        } catch (OtpThrottledException $e) {
            $this->abandon($request);

            return $this->back()->with('warning', $e->getMessage());
        } catch (OtpDeliveryException) {
            $this->abandon($request);
            $what = $type === 'email' ? 'an email' : 'a WhatsApp message';

            return $this->back()->withInput()->with('danger', "We could not send {$what} to one of the addresses. Check the new {$this->noun($type)} and try again.");
        } catch (Throwable $e) {
            $this->abandon($request);

            throw $e;
        }

        return $this->back()->with('success', 'We sent a code to your current and your new '.$this->noun($type).'.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validateWithBag('contactOtp', [
            'code_current' => ['nullable', 'string', 'max:12'],
            'code_new' => ['nullable', 'string', 'max:12'],
        ]);

        $user = $request->user();
        $pending = PendingStep::contactChange($request->session());

        if (! $pending->active()) {
            return $this->back()->with('warning', 'That request expired. Please start again.');
        }

        $type = $pending->get('type');
        $value = $pending->get('value');
        $purposes = self::purposes($type);
        $targets = ['current' => $type === 'email' ? $user->email : $user->mobile, 'new' => $value];
        $errors = [];

        foreach (['current', 'new'] as $side) {
            if ($pending->get("{$side}_ok")) {
                continue;
            }

            $input = (string) $request->input("code_{$side}");

            if ($input === '') {
                $errors["code_{$side}"] = 'Enter the code.';

                continue;
            }

            $result = $this->otp->verify($user, $purposes[$side], $input, $targets[$side]);

            if ($result === OtpResult::Valid) {
                $pending->set("{$side}_ok", true);
            } elseif ($result === OtpResult::Locked) {
                $this->abandon($request);

                return $this->back()->with('danger', $result->message().' Please start the change again.');
            } else {
                $errors["code_{$side}"] = $result->message();
            }
        }

        if ($errors) {
            return $this->back()->withErrors($errors, 'contactOtp');
        }

        $field = $type === 'email' ? 'email' : 'mobile';

        // The new contact could have been taken by someone else since the request.
        if (User::where($field, $value)->whereKeyNot($user->id)->exists()) {
            $this->abandon($request);

            return $this->back()->with('danger', "That {$this->noun($type)} is now linked to another account.");
        }

        $old = $user->{$field};
        $user->forceFill($type === 'email'
            ? ['email' => $value, 'email_verified_at' => now()]
            : ['mobile' => $value])->save();
        $pending->clear();

        // Any code already sent to the old contact is now useless.
        $this->otp->invalidate($user, OtpPurpose::Login);
        $this->otp->invalidate($user, OtpPurpose::LoginEmail);
        $this->otp->invalidate($user, OtpPurpose::PasswordReset);
        // Both contacts receive sign-in codes: every other remembered browser must prove the new one.
        app(TrustedDevices::class)->forgetAll($user, keepCurrent: true);

        $this->log->record("{$field}.changed", $user, ['from' => self::mask($type, $old), 'to' => self::mask($type, $value)]);

        return $this->back()->with('success', $type === 'email' ? 'Your email address has been updated.' : 'Your WhatsApp number has been updated.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pending = PendingStep::contactChange($request->session());

        if (! $pending->active()) {
            return $this->back()->with('warning', 'That request expired. Please start again.');
        }

        $purposes = self::purposes($pending->get('type'));

        try {
            if (! $pending->get('current_ok')) {
                $this->otp->send($user, $purposes['current'], null, $request->ip());
            }
            if (! $pending->get('new_ok')) {
                $this->otp->send($user, $purposes['new'], $pending->get('value'), $request->ip());
            }
        } catch (OtpThrottledException $e) {
            return $this->back()->with('warning', $e->getMessage());
        } catch (OtpDeliveryException) {
            return $this->back()->with('danger', 'We could not send the code right now. Please try again shortly.');
        }

        return $this->back()->with('success', 'New codes are on their way.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->abandon($request);

        return $this->back();
    }

    private function validateNewValue(Request $request, User $user, string $type): string
    {
        if ($type === 'email') {
            $request->merge(['value' => mb_strtolower(trim((string) $request->input('value')))]);
            $rules = ['required', 'string', 'max:255', 'email:rfc,strict', Rule::notIn([mb_strtolower($user->email)]), Rule::unique('users', 'email')->ignore($user->id)];
            $messages = [
                'value.required' => 'Enter your new email address.',
                'value.email' => 'Enter a valid email address.',
                'value.not_in' => 'This is already your email address.',
                'value.unique' => 'This email address is linked to another account.',
            ];
        } else {
            $request->merge(['value' => preg_replace('/\D+/', '', (string) $request->input('value'))]);
            $rules = ['required', 'regex:'.Phone::LOCAL_PATTERN, Rule::notIn([$user->mobile]), Rule::unique('users', 'mobile')->ignore($user->id)];
            $messages = [
                'value.required' => 'Enter your new WhatsApp number.',
                'value.regex' => 'Enter a valid 10-digit Indian mobile number.',
                'value.not_in' => 'This is already your WhatsApp number.',
                'value.unique' => 'This number is linked to another account.',
            ];
        }

        return $request->validateWithBag($type, ['value' => $rules], $messages)['value'];
    }

    private function abandon(Request $request): void
    {
        $pending = PendingStep::contactChange($request->session());

        if ($pending->active()) {
            foreach (self::purposes($pending->get('type')) as $purpose) {
                $this->otp->invalidate($request->user(), $purpose);
            }
        }

        $pending->clear();
    }

    private function noun(string $type): string
    {
        return $type === 'email' ? 'email address' : 'WhatsApp number';
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('account.profile');
    }
}
