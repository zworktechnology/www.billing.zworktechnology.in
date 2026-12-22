<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'event', 'ip_address', 'user_agent', 'context'];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: string, 1: string} [remixicon class, tone] */
    public function style(): array
    {
        return match (true) {
            $this->event === 'login.success' => ['ri-login-circle-line', 'ok'],
            in_array($this->event, ['login.failed', 'otp.failed', 'otp.locked', 'login.blocked'], true) => ['ri-error-warning-line', 'danger'],
            str_starts_with($this->event, 'password') => ['ri-key-2-line', 'warn'],
            str_starts_with($this->event, 'authenticator') => ['ri-smartphone-line', $this->event === 'authenticator.enabled' ? 'ok' : 'warn'],
            str_starts_with($this->event, 'two_factor') => ['ri-shield-keyhole-line', 'info'],
            str_starts_with($this->event, 'recovery_codes') => ['ri-lifebuoy-line', 'warn'],
            str_starts_with($this->event, 'mobile') => ['ri-whatsapp-line', 'ok'],
            str_starts_with($this->event, 'email') => ['ri-mail-line', 'info'],
            str_starts_with($this->event, 'session') => ['ri-device-line', 'info'],
            $this->event === 'otp.sent' => ['ri-message-3-line', 'info'],
            $this->event === 'account.activated' => ['ri-user-follow-line', 'ok'],
            $this->event === 'access.suspended' => ['ri-user-forbid-line', 'danger'],
            str_starts_with($this->event, 'access') => ['ri-user-shared-line', 'primary'],
            $this->event === 'logout' => ['ri-logout-box-r-line', 'muted'],
            default => ['ri-user-settings-line', 'primary'],
        };
    }

    public function label(): string
    {
        return match ($this->event) {
            'login.success' => 'Signed in',
            'login.failed' => 'Failed sign-in attempt',
            'login.blocked' => 'Sign-in blocked (inactive account)',
            'otp.sent' => 'Verification code sent',
            'otp.failed' => 'Wrong verification code',
            'otp.locked' => 'Code locked after too many attempts',
            'logout' => 'Signed out',
            'password.changed' => 'Password changed',
            'password.reset' => 'Password reset',
            'profile.updated' => 'Profile updated',
            'avatar.changed' => 'Profile picture changed',
            'avatar.removed' => 'Profile picture removed',
            'mobile.changed' => 'WhatsApp number changed',
            'email.changed' => 'Email address changed',
            'authenticator.enabled' => 'Authenticator app turned on',
            'authenticator.disabled' => 'Authenticator app removed',
            'two_factor.main' => ($this->context['method'] ?? 'A method').' made the main sign-in method',
            'two_factor.on' => ($this->context['method'] ?? 'Sign-in').' codes turned on',
            'two_factor.off' => ($this->context['method'] ?? 'Sign-in').' codes turned off',
            'recovery_codes.created' => 'New recovery codes made',
            'recovery_codes.used' => 'Signed in with a recovery code',
            'branch.switched' => 'Switched branch',
            'trusted_devices.forgotten' => 'Forgot remembered devices',
            'access.invited' => 'Gave access to '.($this->context['user'] ?? 'a user'),
            'access.resent' => 'Resent activation link to '.($this->context['user'] ?? 'a user'),
            'access.cancelled' => 'Cancelled invitation for '.($this->context['user'] ?? 'a user'),
            'access.updated' => 'Updated access for '.($this->context['user'] ?? 'a user'),
            'access.suspended' => 'Suspended '.($this->context['user'] ?? 'a user'),
            'access.restored' => 'Restored access for '.($this->context['user'] ?? 'a user'),
            'account.activated' => 'Activated account',
            'session.revoked' => 'Signed out a device',
            'session.revoked_others' => 'Signed out all other devices',
            default => ucfirst(str_replace(['.', '_'], ' ', $this->event)),
        };
    }
}
