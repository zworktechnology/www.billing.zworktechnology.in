<?php

namespace Tests\Feature\Auth;

use App\Services\WhatsApp\OtpSender;
use App\Services\WhatsApp\WhatsAppDeliveryException;

class FakeOtpSender implements OtpSender
{
    /** @var array<int, array{to: string, code: string}> */
    public array $sent = [];

    public bool $fail = false;

    public function sendOtp(string $msisdn, string $code): ?string
    {
        if ($this->fail) {
            throw new WhatsAppDeliveryException('WhatsApp rejected the message.', '#131026 Message undeliverable', 400);
        }

        $this->sent[] = ['to' => $msisdn, 'code' => $code];

        return 'wamid.fake'.count($this->sent);
    }

    /** @var array<int, array{to: string, name: string, by: string, role: string, days: int, token: string}> */
    public array $activations = [];

    public function sendActivation(string $msisdn, string $name, string $invitedBy, string $role, int $days, string $token): ?string
    {
        if ($this->fail) {
            throw new WhatsAppDeliveryException('WhatsApp rejected the message.', '#132001 Template name does not exist', 404);
        }

        $this->activations[] = ['to' => $msisdn, 'name' => $name, 'by' => $invitedBy, 'role' => $role, 'days' => $days, 'token' => $token];

        return 'wamid.act'.count($this->activations);
    }

    public function lastCode(): ?string
    {
        return end($this->sent)['code'] ?? null;
    }

    public function lastTo(): ?string
    {
        return end($this->sent)['to'] ?? null;
    }
}
