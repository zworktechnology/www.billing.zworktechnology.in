<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a proforma, tax or non tax invoice. */
abstract class SalesItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'description', 'hsn', 'quantity', 'unit', 'rate', 'tax_rate', 'amount', 'tax'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'rate' => 'decimal:2', 'tax_rate' => 'decimal:2', 'amount' => 'decimal:2', 'tax' => 'decimal:2'];
    }

    /** "15 D" */
    public function quantityLabel(): string
    {
        return (float) $this->quantity.' '.$this->unit;
    }

    public function total(): float
    {
        return round((float) $this->amount + (float) $this->tax, 2);
    }
}
