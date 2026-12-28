<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use App\Support\AmountInWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A payment from a customer. App\Services\Settlement divides it over the customer's bills.
 * A deleted one was cancelled first, so its money never counts, and its number is not used again.
 */
class Receipt extends Model
{
    use HasUid, SoftDeletes;

    public const DOCUMENT = 'receipt';

    public const MODULE = 'payment-receipts';

    public const TAB = 'payment-receipts';

    public const LABEL = 'Payment receipt';

    /** Stands for the customer's old balance among the uids of the bills a payment is for. */
    public const OLD_BALANCE = 'old';

    public const STATUSES = ['received' => ['Received', 'chip--ok'], 'cancelled' => ['Cancelled', 'chip--muted']];

    protected $fillable = ['party_id', 'bank_account_id', 'receipt_date', 'amount', 'method', 'reference', 'notes', 'seller', 'buyer'];

    protected function casts(): array
    {
        return ['receipt_date' => 'immutable_date', 'amount' => 'decimal:2', 'seller' => 'array', 'buyer' => 'array', 'cancelled_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function financialYear(): BelongsTo
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function bankEntry(): BelongsTo
    {
        return $this->belongsTo(BankEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The old balance and the bills it paid, in the order they were paid. */
    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class)->orderByRaw('invoice_id is not null')->orderBy('id');
    }

    /** The next number of this month. Deleted ones still count. Call inside a transaction. */
    public static function nextSequence(FinancialYear $year, string $month): int
    {
        return (int) self::withTrashed()->where('financial_year_id', $year->id)->where('month', $month)->lockForUpdate()->max('sequence') + 1;
    }

    public function status(): string
    {
        return $this->cancelled_at ? 'cancelled' : 'received';
    }

    public function methodLabel(): string
    {
        return BankEntry::METHODS[$this->method] ?? $this->method;
    }

    /** What no bill needed yet: the customer's advance. */
    public function advance(): float
    {
        return $this->cancelled_at ? 0.0 : round((float) $this->amount - (float) $this->allocations->sum('amount'), 2);
    }

    public function amountInWords(): string
    {
        return AmountInWords::money((string) $this->amount);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $term === '' ? $query : $query->where(fn (Builder $q) => $q->where('number', 'like', $like)->orWhere('reference', 'like', $like)
            ->orWhereHas('party', fn ($p) => $p->withTrashed()->where(fn ($n) => $n->where('company_name', 'like', $like)->orWhere('name', 'like', $like)))
            ->orWhereHas('allocations.invoice', fn ($i) => $i->where('number', 'like', $like)));
    }
}
