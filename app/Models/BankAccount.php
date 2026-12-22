<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bank account, credit card or cash in hand, used by one or more branches.
 * Its balance is worked out from its entries each time, so it can't drift away from them.
 * What is owed on a credit card is a balance below zero; paying the card is a transfer to it.
 */
class BankAccount extends Model
{
    use HasFactory, HasUid;

    public const TYPES = ['current' => 'Current account', 'savings' => 'Savings account', 'overdraft' => 'Overdraft / cash credit', 'card' => 'Credit card', 'cash' => 'Cash in hand'];

    public const BILL_DAY = 21;

    protected $fillable = [
        'name', 'type', 'bank_name', 'holder', 'account_number', 'ifsc', 'bank_branch', 'upi_id', 'upi_number',
        'overdraft_limit', 'bill_day', 'opening_balance', 'opening_date', 'notes', 'is_active',
    ];

    protected $attributes = ['type' => 'current', 'opening_balance' => 0, 'is_active' => true];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return [
            'account_number' => 'encrypted',
            'overdraft_limit' => 'decimal:2',
            'bill_day' => 'integer',
            'opening_balance' => 'decimal:2',
            'opening_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->orderBy('name');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BankEntry::class);
    }

    /** Loads what balance() needs in one query. */
    public function scopeWithBalance(Builder $query): void
    {
        $query->withSum(['entries as money_in' => fn ($q) => $q->where('direction', 'in')], 'amount')
            ->withSum(['entries as money_out' => fn ($q) => $q->where('direction', 'out')], 'amount');
    }

    public function balance(): float
    {
        if (! array_key_exists('money_in', $this->attributes)) {
            return self::withBalance()->findOrFail($this->id)->balance();
        }

        return round((float) $this->opening_balance + (float) $this->money_in - (float) $this->money_out, 2);
    }

    /** The lowest balance the account may reach: zero, or minus the overdraft or card limit. Null when no limit is entered. */
    public function floor(): ?float
    {
        if (! $this->mayOwe()) {
            return 0.0;
        }

        return $this->overdraft_limit === null ? null : -(float) $this->overdraft_limit;
    }

    /** Whether it can go below zero. */
    public function mayOwe(): bool
    {
        return in_array($this->type, ['overdraft', 'card'], true);
    }

    /** What is wrong when the balance is lower than floor(). */
    public function belowFloor(): string
    {
        return match ($this->type) {
            'overdraft' => 'over its overdraft limit',
            'card' => 'over its card limit',
            default => 'below zero',
        };
    }

    public function isCard(): bool
    {
        return $this->type === 'card';
    }

    /** The day of the month a credit card's bill is made. */
    public function billDay(): int
    {
        return $this->bill_day ?? self::BILL_DAY;
    }

    public function isCash(): bool
    {
        return $this->type === 'cash';
    }

    public function maskedNumber(): ?string
    {
        return $this->account_number ? '•••• '.substr($this->account_number, -4) : null;
    }
}
