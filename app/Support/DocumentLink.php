<?php

namespace App\Support;

use App\Models\Party;
use App\Models\Receipt;
use App\Models\SalesDocument;

/** Addresses of the invoice and payment receipt pages, which exist twice: in their own menu, and inside a customer's page. */
class DocumentLink
{
    public const CUSTOMER = 'inside_customer';

    /** The customer whose page we are in, set by the InsideCustomer middleware. */
    public static function customer(): ?Party
    {
        return request()->attributes->get(self::CUSTOMER);
    }

    /**
     * @param  string  $page  index, create, store, show, edit, update, cancel, restore or destroy
     * @param  SalesDocument|Receipt|class-string<SalesDocument|Receipt>  $document  the class is enough for the first three
     */
    public static function to(string $page, SalesDocument|Receipt|string $document, ?Party $customer = null): string
    {
        $customer ??= self::customer();
        $record = in_array($page, ['index', 'create', 'store'], true) ? null : $document;

        return match (true) {
            $customer === null => route($document::MODULE.".{$page}", array_filter([$record])),
            $page === 'index' => route('customers.tab', [$customer, $document::TAB]),
            default => route('customers.'.$document::MODULE.".{$page}", array_filter([$customer, $record])),
        };
    }

    /** The list with the month of this document open, like after deleting it. Inside a customer's page there are no months. */
    public static function month(SalesDocument|Receipt $document): string
    {
        $month = ($document instanceof Receipt ? $document->receipt_date : $document->invoice_date)->format('Y-m');

        return self::to('index', $document).(self::customer() || $month === today()->format('Y-m') ? '' : '?period='.$month);
    }
}
