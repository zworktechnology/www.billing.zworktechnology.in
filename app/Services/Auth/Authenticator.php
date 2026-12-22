<?php

namespace App\Services\Auth;

use App\Enums\OtpResult;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * Sign-in codes from an authenticator app (TOTP, RFC 6238): 6 digits, new every 30 seconds.
 *
 *  - the shared secret is stored encrypted and never shown again after setup
 *  - each code works once: only steps newer than the last used one are accepted
 *  - wrong guesses are limited per account, across browsers and sign-in attempts
 */
class Authenticator
{
    public const DIGITS = 6;

    /** Accept one step either side, for phone clocks that are slightly off. */
    private const WINDOW = 1;

    public function __construct(
        private readonly Google2FA $totp,
        private readonly AuthLogger $log,
        private readonly TrustedDevices $trusted,
    ) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    /** The otpauth:// address an authenticator app understands. */
    public function uri(User $user, string $secret): string
    {
        return $this->totp->getQRCodeUrl(config('otp.app_issuer'), $user->email ?: $user->username, $secret);
    }

    public function qrSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($uri);

        // Drop the XML declaration so it can sit inside HTML.
        return trim(substr($svg, strpos($svg, '<svg')));
    }

    /** Turn it on, once the user has proved their app shows the right code. */
    public function enable(User $user, string $secret, string $code): bool
    {
        $step = $this->matchingStep($secret, $code, 0);

        if ($step === null) {
            return false;
        }

        $user->forceFill([
            'authenticator_secret' => $secret,
            'authenticator_enabled_at' => now(),
            'authenticator_last_step' => $step,
        ])->save();

        RateLimiter::clear($this->limitKey($user));
        // A new second factor: every other remembered browser must prove it again.
        $this->trusted->forgetAll($user, keepCurrent: true);
        $this->log->record('authenticator.enabled', $user);

        return true;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'authenticator_secret' => null,
            'authenticator_enabled_at' => null,
            'authenticator_last_step' => null,
        ])->save();

        $this->log->record('authenticator.disabled', $user);
    }

    public function verify(User $user, string $code): OtpResult
    {
        if (! $user->hasAuthenticator()) {
            return OtpResult::Expired;
        }

        $key = $this->limitKey($user);

        // Count first, so parallel guesses cannot slip past the limit.
        if (RateLimiter::hit($key, config('otp.app_lock_minutes') * 60) > config('otp.app_max_attempts')) {
            return OtpResult::Locked;
        }

        $step = $this->matchingStep($user->authenticator_secret, $code, (int) $user->authenticator_last_step);

        // Claim the step atomically: the same code cannot sign in twice.
        $claimed = $step !== null && User::whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('authenticator_last_step')->orWhere('authenticator_last_step', '<', $step))
            ->update(['authenticator_last_step' => $step]) === 1;

        if ($claimed) {
            RateLimiter::clear($key);

            return OtpResult::Valid;
        }

        $locked = RateLimiter::attempts($key) >= config('otp.app_max_attempts');
        $this->log->record($locked ? 'otp.locked' : 'otp.failed', $user, ['purpose' => 'login_app']);

        return $locked ? OtpResult::Locked : OtpResult::Invalid;
    }

    private function matchingStep(string $secret, string $code, int $after): ?int
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $step = $this->totp->verifyKeyNewer($secret, $code, $after, self::WINDOW);

        return is_int($step) ? $step : null;
    }

    private function limitKey(User $user): string
    {
        return 'authenticator:'.$user->id;
    }
}
