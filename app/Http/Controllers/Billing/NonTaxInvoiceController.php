<?php

namespace App\Http\Controllers\Billing;

use App\Models\NonTaxInvoice;

class NonTaxInvoiceController extends SalesDocumentController
{
    protected const MODEL = NonTaxInvoice::class;
}
