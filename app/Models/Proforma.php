<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An offer with GST or without, not a bill: it is not part of GST returns and no money is owed on it. */
class Proforma extends SalesDocument
{
    use HasFactory;

    public const DOCUMENT = 'proforma';

    public const MODULE = 'proformas';

    public const TAB = 'proforma-invoices';

    public const LABEL = 'Proforma invoice';

    public const DEADLINE = ['valid_until', 'Valid until'];

    public const STATUSES = ['open' => ['Open', 'chip--ok'], 'invoiced' => ['Invoiced', 'chip--ok'], 'expired' => ['Expired', 'chip--warn'], 'cancelled' => ['Cancelled', 'chip--muted']];

    /** Needed for its status. */
    protected $with = ['taxInvoices', 'nonTaxInvoices'];

    protected $fillable = [
        'party_id', 'bank_account_id', 'invoice_date', 'valid_until', 'with_tax', 'interstate',
        'amount', 'tax', 'discount', 'round_off', 'net', 'seller', 'buyer', 'payment', 'message', 'notes',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ProformaItem::class)->orderBy('position');
    }

    public function taxInvoices(): HasMany
    {
        return $this->hasMany(TaxInvoice::class);
    }

    public function nonTaxInvoices(): HasMany
    {
        return $this->hasMany(NonTaxInvoice::class);
    }

    /** Cancelled and deleted invoices don't count, so it can be converted again. */
    public function invoice(): ?Invoice
    {
        return $this->taxInvoices->concat($this->nonTaxInvoices)->firstWhere('cancelled_at', null);
    }

    /** The same rules as status(). */
    public function scopeOfStatus(Builder $query, string $status): void
    {
        $live = fn ($q) => $q->whereNull('cancelled_at');
        $free = fn (Builder $q) => $q->whereNull('cancelled_at')->whereDoesntHave('taxInvoices', $live)->whereDoesntHave('nonTaxInvoices', $live);

        match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'invoiced' => $query->whereNull('cancelled_at')->where(fn (Builder $q) => $q->whereHas('taxInvoices', $live)->orWhereHas('nonTaxInvoices', $live)),
            'expired' => $query->tap($free)->whereDate('valid_until', '<', today()),
            'open' => $query->tap($free)->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today())),
        };
    }

    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->invoice() !== null => 'invoiced',
            $this->valid_until !== null && $this->valid_until->lt(today()) => 'expired',
            default => 'open',
        };
    }
}
