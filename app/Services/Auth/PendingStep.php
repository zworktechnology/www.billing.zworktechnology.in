<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * A short-lived, session-bound step in a multi-step flow (password → OTP,
 * forgot → OTP → new password, new email / mobile → OTP to old and new). Nothing is put in URLs.
 */
class PendingStep
{
    public function __construct(private readonly Session $session, private readonly string $key) {}

    public static function login(Session $s): self
    {
        return new self($s, 'auth.pending_login');
    }

    public static function passwordReset(Session $s): self
    {
        return new self($s, 'auth.pending_reset');
    }

    /** Email or WhatsApp-number change: codes to the current AND the new contact. */
    public static function contactChange(Session $s): self
    {
        return new self($s, 'auth.pending_contact');
    }

    /** Authenticator app: QR code shown, waiting for the first code from the app. */
    public static function authenticatorSetup(Session $s): self
    {
        return new self($s, 'auth.pending_authenticator');
    }

    public function start(?User $user, array $data = []): void
    {
        $this->session->put($this->key, $data + [
            'user_id' => $user?->getKey(),
            'expires_at' => now()->addMinutes(config('otp.pending_ttl'))->getTimestamp(),
            'verified' => false,
            'misses' => 0,
        ]);
    }

    public function active(): bool
    {
        $data = $this->session->get($this->key);

        if (! is_array($data) || ($data['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->clear();

            return false;
        }

        return true;
    }

    public function get(string $field, mixed $default = null): mixed
    {
        return $this->session->get($this->key.'.'.$field, $default);
    }

    public function set(string $field, mixed $value): void
    {
        $this->session->put($this->key.'.'.$field, $value);
    }

    /** The user is re-read every time so a deactivated account drops out mid-flow. */
    public function user(): ?User
    {
        $id = $this->get('user_id');

        return $id ? User::whereKey($id)->canSignIn()->first() : null;
    }

    public function clear(): void
    {
        $this->session->forget($this->key);
    }
}
