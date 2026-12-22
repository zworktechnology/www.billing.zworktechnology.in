<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case Login = 'login';                                // sign-in code by WhatsApp
    case LoginEmail = 'login_email';                     // sign-in code by email
    case PasswordReset = 'password_reset';
    case MobileChange = 'mobile_change';                 // code to the NEW WhatsApp number
    case MobileChangeCurrent = 'mobile_change_current';  // code to the CURRENT WhatsApp number
    case EmailChange = 'email_change';                   // code to the NEW email address
    case EmailChangeCurrent = 'email_change_current';    // code to the CURRENT email address

    public function viaEmail(): bool
    {
        return in_array($this, [self::LoginEmail, self::EmailChange, self::EmailChangeCurrent], true);
    }

    /** Short line shown in the email / used in logs. */
    public function reason(): string
    {
        return match ($this) {
            self::Login, self::LoginEmail => 'sign in',
            self::PasswordReset => 'reset your password',
            self::MobileChange, self::MobileChangeCurrent => 'change your WhatsApp number',
            self::EmailChange, self::EmailChangeCurrent => 'change your email address',
        };
    }
}
