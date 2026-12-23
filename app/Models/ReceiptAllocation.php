<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of a payment that went to one bill, or to the customer's old balance when it has no invoice. */
class ReceiptAllocation extends Model
{
    protected $fillable = ['invoice_id', 'amount', 'balance'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance' => 'decimal:2'];
    }

    /** What it paid: an invoice number, or "Old balance". */
    public function label(): string
    {
        return $this->invoice->number ?? 'Old balance';
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Bill::class)->withTrashed();
    }
}
