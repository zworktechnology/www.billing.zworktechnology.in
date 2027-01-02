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
     * @param  string  $invitedBy  who added them
     * @param  string  $role  what they were added as, e.g. "Accountant"
     * @param  int  $days  how long the link works
     * @return string|null The provider's message id, when it gives one.
     *
     * @throws WhatsAppDeliveryException
     */
    public function sendActivation(string $msisdn, string $name, string $invitedBy, string $role, int $days, string $token): ?string;
}
