<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A bill the customer has to pay. Tax and non tax invoices share one table; use the two subclasses. */
abstract class Invoice extends SalesDocument
{
    public const DEADLINE = ['due_date', 'Due date'];

    public const STATUSES = [
        'unpaid' => ['Unpaid', 'chip--info'], 'part' => ['Part paid', 'chip--warn'], 'overdue' => ['Overdue', 'chip--danger'],
        'paid' => ['Paid', 'chip--ok'], 'cancelled' => ['Cancelled', 'chip--muted'],
    ];

    /** What customers paid for an invoice. Cancelled receipts don't count. */
    private const RECEIVED = '(select coalesce(sum(a.amount), 0) from receipt_allocations a join receipts r on r.id = a.receipt_id where a.invoice_id = invoices.id and r.cancelled_at is null)';

    protected $table = 'invoices';

    protected $fillable = [
        'party_id', 'bank_account_id', 'invoice_date', 'due_date', 'with_tax', 'interstate',
        'amount', 'tax', 'discount', 'round_off', 'net', 'seller', 'buyer', 'payment', 'message', 'notes',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('type', fn (Builder $query) => $query->where('type', static::DOCUMENT));
        static::creating(function (self $invoice): void {
            $invoice->type = static::DOCUMENT;
            $invoice->project_number = self::nextProjectNumber($invoice->month);
        });
    }

    /** One count a month for both types and all branches. Deleted ones still count. Call inside a transaction. */
    private static function nextProjectNumber(string $month): int
    {
        return (int) static::withoutGlobalScopes()->where('month', $month)->lockForUpdate()->max('project_number') + 1;
    }

    /** NOV01: the month and its place among all invoices of that month. */
    public function projectCode(): string
    {
        return strtoupper(CarbonImmutable::createFromFormat('!my', $this->month)->format('M')).sprintf('%02d', $this->project_number);
    }

    /** Also finds a project code, in any year. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $months = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];

        if (! preg_match('/^\s*('.implode('|', $months).')\s*(\d{1,4})\s*$/i', (string) $term, $code)) {
            return parent::scopeSearch($query, $term);
        }

        $month = sprintf('%02d', array_search(strtoupper($code[1]), $months, true) + 1);

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $c) => $c->where('month', 'like', $month.'%')->where('project_number', (int) $code[2]))
            ->orWhere(fn (Builder $other) => parent::scopeSearch($other, $term)));
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'invoice_id')->orderBy('position');
    }

    /** The proforma it was made from. */
    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Proforma::class)->withTrashed();
    }

    /** Its share of each payment, oldest first, without cancelled receipts. */
    public function payments(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class, 'invoice_id')->whereHas('receipt', fn ($q) => $q->whereNull('cancelled_at'))->orderBy('id');
    }

    /** Loads what received() needs in the same query. */
    public function scopeWithReceived(Builder $query): void
    {
        $query->select('invoices.*')->selectRaw(self::RECEIVED.' as received');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereRaw('round(net - '.self::RECEIVED.', 2) > 0');
    }

    public function scopePaid(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereRaw('round(net - '.self::RECEIVED.', 2) <= 0');
    }

    /** The same rules as status(). */
    public function scopeOfStatus(Builder $query, string $status): void
    {
        $late = fn (Builder $q) => $q->whereDate('due_date', '<', today());
        $onTime = fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('due_date')->orWhereDate('due_date', '>=', today()));

        match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'paid' => $query->paid(),
            'overdue' => $query->open()->tap($late),
            'part' => $query->open()->tap($onTime)->whereRaw(self::RECEIVED.' > 0'),
            'unpaid' => $query->open()->tap($onTime)->whereRaw(self::RECEIVED.' = 0'),
        };
    }

    /** The order bills are paid in. */
    public function scopeOldestFirst(Builder $query): void
    {
        $query->orderBy('invoice_date')->orderBy('id');
    }

    /** What is left to pay on all invoices of a query. */
    public static function outstanding(Builder $query): float
    {
        return round((float) $query->sum(DB::raw('net - '.self::RECEIVED)), 2);
    }

    /** The same sum as a column, for use inside another query. */
    public function scopeSelectOutstanding(Builder $query): void
    {
        $query->selectRaw('coalesce(sum(net - '.self::RECEIVED.'), 0)');
    }

    public function received(): float
    {
        return round((float) ($this->attributes['received'] ?? $this->payments()->sum('amount')), 2);
    }

    public function balance(): float
    {
        return $this->cancelled_at ? 0.0 : round((float) $this->net - $this->received(), 2);
    }

    public function due(): float
    {
        return $this->balance();
    }

    public function status(): string
    {
        if ($this->cancelled_at) {
            return 'cancelled';
        }

        $received = $this->received();

        return match (true) {
            $received >= (float) $this->net => 'paid',
            $this->due_date !== null && $this->due_date->lt(today()) => 'overdue',
            $received > 0 => 'part',
            default => 'unpaid',
        };
    }
}
