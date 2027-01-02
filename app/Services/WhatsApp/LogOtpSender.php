<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Log;

/**
 * Local-development sender: writes the code to the application log instead of
 * calling Meta. AppServiceProvider refuses to bind it in production.
 */
class LogOtpSender implements OtpSender
{
    public function sendOtp(string $msisdn, string $code): ?string
    {
        Log::info('[WhatsApp OTP — log driver, NOT SENT] to ****'.substr($msisdn, -4).': '.$code);

        return null;
    }

    public function sendActivation(string $msisdn, string $name, string $invitedBy, string $role, int $days, string $token): ?string
    {
        Log::info('[WhatsApp activation — log driver, NOT SENT] to ****'.substr($msisdn, -4).": {$name}, added by {$invitedBy} as {$role}, valid {$days} days: ".route('activation.show', $token));

        return null;
    }
}
