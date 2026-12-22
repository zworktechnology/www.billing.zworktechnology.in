<?php

namespace App\Enums;

use App\Models\User;

/** Where the second sign-in step gets its code from. */
enum SignInMethod: string
{
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case App = 'app';
    case Recovery = 'recovery'; // single-use backup code; never the main method

    /** @return non-empty-list<self> methods that are on for this user, in display order (without recovery codes) */
    public static function availableTo(User $user): array
    {
        $off = $user->two_factor_off ?? [];

        $on = array_values(array_filter([
            $user->hasAuthenticator() ? self::App : null,
            $user->mobile && ! in_array(self::WhatsApp->value, $off, true) ? self::WhatsApp : null,
            $user->email && ! in_array(self::Email->value, $off, true) ? self::Email : null,
        ]));

        // Never leave someone without a way in.
        return $on ?: [$user->mobile ? self::WhatsApp : self::Email];
    }

    /** What the user may pick on the sign-in page. @return non-empty-list<self> */
    public static function choicesFor(User $user): array
    {
        return [...self::availableTo($user), ...($user->recovery_codes ? [self::Recovery] : [])];
    }

    /** The user's main method; if they never chose, the app once set up, else WhatsApp. */
    public static function defaultFor(User $user): self
    {
        $on = self::availableTo($user);
        $main = self::tryFrom((string) $user->two_factor_main);

        return in_array($main, $on, true) ? $main : $on[0];
    }

    /** The purpose of the code we send, or null when nothing is sent (app, recovery code). */
    public function purpose(): ?OtpPurpose
    {
        return match ($this) {
            self::WhatsApp => OtpPurpose::Login,
            self::Email => OtpPurpose::LoginEmail,
            self::App, self::Recovery => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
            self::App => 'Authenticator app',
            self::Recovery => 'Recovery code',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::WhatsApp => 'ri-whatsapp-line',
            self::Email => 'ri-mail-line',
            self::App => 'ri-smartphone-line',
            self::Recovery => 'ri-lifebuoy-line',
        };
    }
}
