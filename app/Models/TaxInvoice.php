<?php

namespace App\Models;

/** A bill with GST. One that is already in a GST return should be cancelled, not deleted. */
class TaxInvoice extends Invoice
{
    public const DOCUMENT = 'tax';

    public const MODULE = 'tax-invoices';

    public const TAB = 'tax-invoices';

    public const LABEL = 'Tax invoice';

    public static function taxed(): bool
    {
        return true;
    }
}
