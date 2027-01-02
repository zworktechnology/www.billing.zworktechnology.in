<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends OTPs through the official Meta WhatsApp Cloud API using an approved
 * "Authentication" category template (body {{1}} = code, copy-code button = code).
 */
class MetaCloudOtpSender implements OtpSender
{
    public function __construct(private readonly array $config) {}

    public function sendOtp(string $msisdn, string $code): ?string
    {
        $components = [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
        ];

        if ($this->config['otp_has_button'] ?? true) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $code]],
            ];
        }

        return $this->sendTemplate($msisdn, 'otp_template', $this->config['otp_language'] ?? 'en_US', $components);
    }

    public function sendActivation(string $msisdn, string $name, string $invitedBy, string $role, int $days, string $token): ?string
    {
        // Hello {{1}} … {{2}} has added you to Zwork Billing as {{3}} … The link expires in {{4}} days.
        return $this->sendTemplate($msisdn, 'activation_template', $this->config['activation_language'] ?? 'en_US', [
            ['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => $name],
                ['type' => 'text', 'text' => $invitedBy],
                ['type' => 'text', 'text' => $role],
                ['type' => 'text', 'text' => (string) $days],
            ]],
            // Button URL in the template: <APP_URL>/activate/{{1}}
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $token]]],
        ]);
    }

    private function sendTemplate(string $msisdn, string $templateKey, string $language, array $components): string
    {
        foreach (['phone_number_id', 'access_token', $templateKey] as $key) {
            if (blank($this->config[$key] ?? null)) {
                throw new WhatsAppDeliveryException('WhatsApp is not configured.', "services.whatsapp.{$key} is empty.");
            }
        }

        $url = rtrim($this->config['api_url'], '/').'/'.$this->config['phone_number_id'].'/messages';

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $msisdn,
            'type' => 'template',
            'template' => [
                'name' => $this->config[$templateKey],
                'language' => ['code' => $language],
                'components' => $components,
            ],
        ];

        try {
            $response = Http::withToken($this->config['access_token'])
                ->acceptJson()
                ->timeout($this->config['timeout'] ?? 10)
                // Retry only transient failures; a 4xx (bad template, bad number) will not fix itself.
                ->retry(2, 300, fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()), throw: false)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::error('WhatsApp: connection failed', ['template' => $this->config[$templateKey], 'error' => $e->getMessage()]);

            throw new WhatsAppDeliveryException('Could not reach WhatsApp.', 'Connection to Meta failed or timed out.', previous: $e);
        }

        if ($response->failed() || blank($response->json('messages.0.id'))) {
            // Never log the code, the link token or the access token; Meta's error object is safe to log.
            Log::error('WhatsApp: Meta rejected the message', [
                'template' => $this->config[$templateKey],
                'status' => $response->status(),
                'error' => $response->json('error'),
            ]);

            $error = $response->json('error');
            $detail = is_array($error)
                ? trim(sprintf('#%s %s %s', $error['code'] ?? '?', $error['message'] ?? '', $error['error_data']['details'] ?? ''))
                : 'HTTP '.$response->status();

            throw new WhatsAppDeliveryException('WhatsApp rejected the message.', mb_substr($detail, 0, 480), $response->status());
        }

        return (string) $response->json('messages.0.id');
    }
}
