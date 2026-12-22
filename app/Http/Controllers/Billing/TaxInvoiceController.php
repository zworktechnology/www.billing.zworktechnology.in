<?php

namespace App\Http\Controllers\Billing;

use App\Models\TaxInvoice;

class TaxInvoiceController extends SalesDocumentController
{
    protected const MODEL = TaxInvoice::class;
}
