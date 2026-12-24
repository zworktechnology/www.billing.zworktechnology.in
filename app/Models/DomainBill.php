<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;

/** One yearly renewal that was billed: with a proforma or an invoice, or marked by hand with the number of a bill made outside this software. */
class DomainBill extends Model
{
    use HasUid;

    protected $fillable = ['service', 'due_date', 'proforma_id', 'invoice_id', 'bill_number', 'paid_on', 'created_by'];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date', 'paid_on' => 'immutable_date'];
    }

    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Proforma::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function byHand(): bool
    {
        return $this->proforma_id === null && $this->invoice_id === null;
    }

    /** Null when marked by hand, or when it was deleted. */
    public function document(): ?SalesDocument
    {
        return $this->invoice ?? $this->proforma;
    }

    /** The bill the customer pays: the invoice, also when the renewal was billed with a proforma that became one. */
    public function payable(): ?SalesDocument
    {
        return $this->invoice ?? $this->proforma?->invoice() ?? $this->proforma;
    }

    /**
     * Whether the customer paid. Invoices know it from the payment receipts; a bill made outside this software is marked by hand.
     *
     * @return array{0: string, 1: string}|null label and chip; null when it was deleted
     */
    public function payment(): ?array
    {
        $bill = $this->payable();

        return match (true) {
            $this->byHand() => $this->paid_on ? ['Paid', 'chip--ok'] : ['Unpaid', 'chip--info'],
            $bill instanceof Proforma && ! $bill->cancelled_at => ['No invoice yet', 'chip--warn'],
            default => $bill ? $bill::STATUSES[$bill->status()] : null,
        };
    }

    public function isUnpaid(): bool
    {
        $bill = $this->payable();

        return $this->counts() && ($this->byHand() ? $this->paid_on === null : ! $bill instanceof Invoice || $bill->balance() > 0);
    }

    /** Who may not see the bill, may not see its payments either. */
    public function paymentVisible(): bool
    {
        return $this->byHand() || (($bill = $this->payable()) && Gate::allows($bill::MODULE.'.view'));
    }

    /** A renewal has to be billed again when its bill was cancelled or deleted. */
    public function counts(): bool
    {
        return $this->byHand() || ($this->document() !== null && $this->document()->cancelled_at === null);
    }
}
