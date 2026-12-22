<?php

namespace App\Models;

/** A bill without GST. */
class NonTaxInvoice extends Invoice
{
    public const DOCUMENT = 'non_tax';

    public const MODULE = 'non-tax-invoices';

    public const TAB = 'non-tax-invoices';

    public const LABEL = 'Non tax invoice';

    public static function taxed(): bool
    {
        return false;
    }
}
