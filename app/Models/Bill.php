<?php

namespace App\Models;

/**
 * Tax and non tax invoices together, for questions about what a customer owes.
 * Every record it finds is a TaxInvoice or a NonTaxInvoice; never create one of these.
 */
class Bill extends Invoice
{
    /** Without the filter on type its parent adds. */
    protected static function booted(): void {}

    public function newFromBuilder($attributes = [], $connection = null)
    {
        $invoice = ((array) $attributes)['type'] === TaxInvoice::DOCUMENT ? new TaxInvoice : new NonTaxInvoice;

        return $invoice->newFromBuilder($attributes, $connection);
    }
}
