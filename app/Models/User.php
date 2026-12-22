<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, HasUid, Notifiable;

    protected $fillable = [
        'name',
        'designation',
        'email',
        'username',
        'mobile',
        'password',
        'active_status',
        'deleted',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'authenticator_secret',
        'recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'activated_at' => 'datetime',
            'force_password_change' => 'boolean',
            'password' => 'hashed',
            'authenticator_secret' => 'encrypted',
            'authenticator_enabled_at' => 'datetime',
            'two_factor_off' => 'array',
            'recovery_codes' => 'encrypted:array',
        ];
    }

    /** active_status: 0 = active, 1 = inactive. deleted: 0 = live, 1 = deleted. */
    public function scopeCanSignIn(Builder $query): void
    {
        $query->where('active_status', 0)->where('deleted', 0);
    }

    public function canSignIn(): bool
    {
        return (int) $this->active_status === 0 && (int) $this->deleted === 0;
    }

    /** Is a Developer or Super Admin: may manage everyone and give any role or permission. */
    public function hasTopRole(): bool
    {
        return $this->hasRole(Access::topRoles());
    }

    public function hasAuthenticator(): bool
    {
        return $this->authenticator_enabled_at !== null && $this->authenticator_secret !== null;
    }

    public function authLogs(): HasMany
    {
        return $this->hasMany(AuthLog::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function invitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class)->latestOfMany();
    }

    /*
    | Access status, as shown on the Access page:
    |  pending   – invited, link still valid, not activated yet
    |  expired   – invited, link expired, not activated yet
    |  active    – can sign in
    |  suspended – switched off after being active (or never invited)
    */

    public function scopeAwaitingActivation(Builder $q): void
    {
        $q->where('active_status', 1)->whereNull('activated_at')->whereHas('invitations', fn ($i) => $i->whereNull('accepted_at'));
    }

    public function scopeAccessStatus(Builder $q, ?string $status): void
    {
        match ($status) {
            'pending' => $q->awaitingActivation()->whereHas('invitations', fn ($i) => $i->whereNull('accepted_at')->where('expires_at', '>', now())),
            'expired' => $q->awaitingActivation()->whereDoesntHave('invitations', fn ($i) => $i->whereNull('accepted_at')->where('expires_at', '>', now())),
            'active' => $q->where('active_status', 0),
            'suspended' => $q->where('active_status', 1)->where(fn ($s) => $s->whereNotNull('activated_at')
                ->orWhereDoesntHave('invitations', fn ($i) => $i->whereNull('accepted_at'))),
            default => null,
        };
    }

    public function accessStatus(): string
    {
        if ((int) $this->active_status === 0) {
            return 'active';
        }

        $invite = $this->invitation;

        if ($this->activated_at === null && $invite && $invite->accepted_at === null) {
            return $invite->expires_at->isFuture() ? 'pending' : 'expired';
        }

        return 'suspended';
    }

    /** Address of the profile picture, or null. It changes with each new picture, so browsers never show an old one. */
    public function avatarUrl(): ?string
    {
        return $this->avatar ? route('avatar', ['user' => $this->uid, 'v' => substr($this->avatar, 0, 8)]) : null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr(count($parts) > 1 ? end($parts) : '', 0, 1));
    }
}
