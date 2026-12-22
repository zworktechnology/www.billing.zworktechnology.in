{{-- Deletes an invoice, proforma or receipt. Takes $document, and $inside in a list or $wide for a full button. --}}
@use('App\Support\DocumentLink')
@use('App\Support\Money')
@if (! ($document instanceof \App\Models\SalesDocument && $document->invoice()) && auth()->user()->can($document::MODULE . '.delete'))
    @php
        $isReceipt = $document instanceof \App\Models\Receipt;
        $paid = $document instanceof \App\Models\Invoice ? $document->received() : 0;
        $about = implode(' ', array_filter([
            $isReceipt && ! $document->cancelled_at ? 'Its invoices are to be paid again, and ' . Money::inr($document->amount) . ' is taken out of the bank account.' : null,
            $paid > 0 ? 'The ' . Money::inr($paid) . ' paid for it goes to other unpaid invoices of this customer, or stays as their advance.' : null,
            $document instanceof \App\Models\TaxInvoice ? 'If it is already in a GST return, cancel it instead.' : null,
            'This can\'t be undone, and its number won\'t be used again.',
        ]));
    @endphp
    <form method="POST" action="{{ DocumentLink::to('destroy', $document, $inside ?? null) }}">
        @csrf
        @method('DELETE')
        <button type="submit" class="{{ isset($wide) ? 'btn btn-outline w-100' : 'icon-btn-sm icon-btn-sm--danger' }}" title="Delete" aria-label="Delete {{ $document->number }}"
            data-confirm="Delete {{ $document->number }}?" data-confirm-note="{{ $about }}" data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i>{{ isset($wide) ? ' Delete' : '' }}</button>
    </form>
@endif
