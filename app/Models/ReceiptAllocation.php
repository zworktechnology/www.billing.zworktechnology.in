<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of a payment that went to one bill. */
class ReceiptAllocation extends Model
{
    protected $fillable = ['invoice_id', 'amount', 'balance'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance' => 'decimal:2'];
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
