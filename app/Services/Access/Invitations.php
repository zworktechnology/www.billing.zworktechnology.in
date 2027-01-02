<?php

namespace App\Services\Access;

use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Auth\AuthLogger;
use App\Services\WhatsApp\OtpSender;
use App\Services\WhatsApp\WhatsAppDeliveryException;
use App\Services\WhatsApp\WhatsAppLog;
use App\Support\Access;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Giving someone access: create their account switched off, send a one-time
 * activation link on WhatsApp, and switch it on once they set a password.
 *
 * The link token is 40 random characters; only its SHA-256 is stored. A new
 * send replaces the token, so older links stop working.
 */
class Invitations
{
    public const PURPOSE = 'account_activation';

    /** Seconds between two sends of the same invitation. */
    public const RESEND_COOLDOWN = 60;

    public function __construct(
        private readonly OtpSender $sender,
        private readonly WhatsAppLog $whatsapp,
        private readonly AuthLogger $log,
    ) {}

    /**
     * @param  array{name: string, username: string, email: string, mobile: string, designation?: ?string, note?: ?string, valid_hours: int, roles?: array, branches?: array}  $data
     * @return array{0: User, 1: ?string} the user, and the delivery error if WhatsApp failed
     */
    public function invite(array $data, User $by): array
    {
        $user = DB::transaction(function () use ($data, $by) {
            $user = User::create([
                'name' => $data['name'],
                'designation' => $data['designation'] ?? null,
                'username' => $data['username'],
                'email' => $data['email'],
                'mobile' => $data['mobile'],
                // Unusable until they choose one through the link.
                'password' => Str::random(64),
                'active_status' => 1,
            ]);

            $user->syncRoles($data['roles'] ?? []);
            $user->branches()->sync($data['branches'] ?? []);

            $user->invitations()->create([
                'invited_by' => $by->id,
                'token_hash' => hash('sha256', Str::random(40)), // replaced on send
                'valid_hours' => (int) $data['valid_hours'],
                'note' => $data['note'] ?? null,
                'expires_at' => now()->addHours((int) $data['valid_hours']),
            ]);

            return $user;
        });

        $this->log->record('access.invited', $by, ['user' => $user->username]);

        return [$user, $this->send($user->invitation, $by)];
    }

    /**
     * Issue a fresh link (new token, full validity again) and send it.
     *
     * @return string|null the delivery error, or null when sent
     */
    public function send(UserInvitation $invitation, ?User $by = null): ?string
    {
        $user = $invitation->user;
        $token = Str::random(40);

        $invitation->forceFill([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours((int) $invitation->valid_hours),
            'sent_at' => now(),
            'send_count' => $invitation->send_count + 1,
        ])->save();

        try {
            $this->whatsapp->attempt($user, self::PURPOSE, Phone::toMsisdn($user->mobile), request()->ip(),
                fn () => $this->sender->sendActivation(
                    Phone::toMsisdn($user->mobile),
                    self::forTemplate($user->name),
                    self::forTemplate($invitation->inviter?->name ?? $by?->name ?? config('app.name')),
                    self::forTemplate($this->addedAs($user)),
                    $invitation->validityDays(),
                    $token,
                ));
        } catch (WhatsAppDeliveryException $e) {
            $error = trim($e->getMessage().' '.$e->detail);
            $invitation->forceFill(['last_error' => mb_substr($error, 0, 500)])->save();

            return $error;
        }

        $invitation->forceFill(['last_error' => null])->save();

        if ($by && $invitation->send_count > 1) {
            $this->log->record('access.resent', $by, ['user' => $user->username]);
        }

        return null;
    }

    /** "Accountant", or "Accountant and Client"; without a role their designation. */
    private function addedAs(User $user): string
    {
        return Access::sortRoles($user->roles)->pluck('name')->join(', ', ' and ') ?: ($user->designation ?: 'a team member');
    }

    /** WhatsApp refuses a template value that is empty or has line breaks, tabs or long runs of spaces. */
    private static function forTemplate(string $value): string
    {
        return Str::limit(Str::squish($value), 60, '');
    }

    public function secondsUntilResend(UserInvitation $invitation): int
    {
        if (! $invitation->sent_at) {
            return 0;
        }

        return max(0, self::RESEND_COOLDOWN - (int) $invitation->sent_at->diffInSeconds(now()));
    }

    /** An invitation that may still be used with this token, or null. */
    public function findOpen(string $token): ?UserInvitation
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        $invitation = UserInvitation::with('user')->where('token_hash', hash('sha256', $token))->first();

        if (! $invitation || ! $invitation->isOpen() || ! $invitation->user
            || $invitation->user->activated_at !== null || (int) $invitation->user->deleted === 1) {
            return null;
        }

        return $invitation;
    }

    /** The user chose a password: switch the account on and close the link. */
    public function accept(UserInvitation $invitation, string $password): User
    {
        $user = $invitation->user;

        DB::transaction(function () use ($invitation, $user, $password) {
            $user->forceFill([
                'password' => $password,
                'password_changed_at' => now(),
                'force_password_change' => false,
                'activated_at' => now(),
                'active_status' => 0,
            ])->save();

            $invitation->forceFill([
                'accepted_at' => now(),
                'token_hash' => hash('sha256', Str::random(40)),
            ])->save();
        });

        $this->log->record('account.activated', $user);

        return $user;
    }

    /** Cancel a not-yet-activated invite: the account is removed, freeing its username, email and number. */
    public function cancel(User $user, User $by): void
    {
        $username = $user->username;
        $user->delete();

        $this->log->record('access.cancelled', $by, ['user' => $username]);
    }

    /** Make a username from a name: "Asha K. Raman" -> "asha.k.raman", unique. */
    public static function suggestUsername(string $name, ?string $ignoreUid = null): string
    {
        $base = Str::of(Str::ascii($name))->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.')->limit(24, '')->trim('.')->toString();

        if (strlen($base) < 3) {
            $base = str_pad($base === '' ? 'user' : $base, 3, '0');
        }

        $candidate = $base;
        for ($i = 2; self::usernameTaken($candidate, $ignoreUid); $i++) {
            $candidate = $base.$i;
        }

        return $candidate;
    }

    public static function usernameTaken(string $username, ?string $ignoreUid = null): bool
    {
        return User::where('username', $username)->when($ignoreUid, fn ($q) => $q->where('uid', '!=', $ignoreUid))->exists();
    }
}
