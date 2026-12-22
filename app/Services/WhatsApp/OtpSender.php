<?php

namespace App\Services\WhatsApp;

interface OtpSender
{
    /**
     * Deliver a one-time code to a WhatsApp number.
     *
     * @param  string  $msisdn  Full international number, digits only (e.g. 919876543210).
     * @return string|null The provider's message id, when it gives one.
     *
     * @throws WhatsAppDeliveryException
     */
    public function sendOtp(string $msisdn, string $code): ?string;

    /**
     * Send the "activate your account" message: an approved Utility template
     * whose URL button ends in the one-time link token.
     *
     * @param  string  $validity  e.g. "3 days"
     * @return string|null The provider's message id, when it gives one.
     *
     * @throws WhatsAppDeliveryException
     */
    public function sendActivation(string $msisdn, string $name, string $validity, string $token): ?string;
}
