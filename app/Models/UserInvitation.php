<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserInvitation extends Model
{
    /** Link lifetimes the admin can choose from, in hours => label. */
    public const VALIDITY = [24 => '24 hours', 72 => '3 days', 168 => '7 days'];

    public const DEFAULT_VALIDITY = 72;

    protected $fillable = ['user_id', 'invited_by', 'token_hash', 'valid_hours', 'note', 'expires_at', 'sent_at', 'send_count', 'last_error', 'accepted_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['valid_hours' => 'integer', 'send_count' => 'integer', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    /** The WhatsApp message counts in days. */
    public function validityDays(): int
    {
        return max(1, intdiv($this->valid_hours, 24));
    }
}
