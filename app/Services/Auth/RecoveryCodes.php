<?php

namespace App\Services\Auth;

use App\Enums\OtpResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Ten single-use codes for signing in when the phone is lost. Stored encrypted
 * (not hashed) so the owner can view them again after confirming their password.
 */
class RecoveryCodes
{
    public const COUNT = 10;

    public function __construct(private readonly AuthLogger $log) {}

    /** Replace every existing code with ten new ones. */
    public function regenerate(User $user): void
    {
        $user->forceFill(['recovery_codes' => array_map(fn () => $this->make(), range(1, self::COUNT))])->save();
        $this->log->record('recovery_codes.created', $user);
    }

    /** Check a code and, if it is right, use it up. */
    public function verify(User $user, string $input): OtpResult
    {
        $key = 'recovery-code:'.$user->id;

        if (RateLimiter::hit($key, config('otp.app_lock_minutes') * 60) > config('otp.app_max_attempts')) {
            return OtpResult::Locked;
        }

        $input = $this->normalise($input);

        // Row lock: two browsers cannot spend the same code.
        $used = DB::transaction(function () use ($user, $input) {
            $codes = User::whereKey($user->id)->lockForUpdate()->first()?->recovery_codes ?? [];
            $left = array_values(array_filter($codes, fn ($c) => ! hash_equals($this->normalise($c), $input)));

            if (count($left) === count($codes)) {
                return false;
            }

            $user->forceFill(['recovery_codes' => $left])->save();

            return true;
        });

        if ($used) {
            RateLimiter::clear($key);
            $this->log->record('recovery_codes.used', $user, ['left' => count($user->recovery_codes)]);

            return OtpResult::Valid;
        }

        $locked = RateLimiter::attempts($key) >= config('otp.app_max_attempts');
        $this->log->record($locked ? 'otp.locked' : 'otp.failed', $user, ['purpose' => 'login_recovery']);

        return $locked ? OtpResult::Locked : OtpResult::Invalid;
    }

    /** e.g. "K7QMX-4TRB9": same look-alike-free alphabet as the one-time codes. */
    private function make(): string
    {
        $alphabet = config('otp.alphabet');
        $code = '';

        for ($i = 0; $i < 10; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    private function normalise(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
