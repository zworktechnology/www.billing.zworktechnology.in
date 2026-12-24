<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One yearly renewal that was billed: with a proforma or an invoice, or marked by hand. */
class DomainBill extends Model
{
    use HasUid;

    protected $fillable = ['service', 'due_date', 'proforma_id', 'invoice_id', 'created_by'];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date'];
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

    /** A renewal has to be billed again when its bill was cancelled or deleted. */
    public function counts(): bool
    {
        return $this->byHand() || ($this->document() !== null && $this->document()->cancelled_at === null);
    }
}
