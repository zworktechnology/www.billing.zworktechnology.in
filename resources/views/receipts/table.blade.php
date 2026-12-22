{{-- Takes $receipts (a page), $showCustomer and, in a customer's page, that customer as $inside. --}}
@use('App\Support\DocumentLink')
<div class="table-responsive">
    <table class="data-table data-table--tight">
        <thead>
            <tr>
                <th scope="col">Number</th>
                <th scope="col">Date</th>
                @if ($showCustomer) <th scope="col">Customer</th> @endif
                <th scope="col">Branch</th>
                <th scope="col">Paid by</th>
                <th scope="col">Invoices paid</th>
                <th scope="col">Status</th>
                <th scope="col" class="num">Amount</th>
                <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receipts as $receipt)
                <tr>
                    <td class="text-nowrap"><a href="{{ DocumentLink::to('show', $receipt, $inside ?? null) }}" class="cell-title">{{ $receipt->number }}</a></td>
                    <td class="text-nowrap">{{ $receipt->receipt_date->format('d M Y') }}</td>
                    @if ($showCustomer) <td>{{ $receipt->party->displayName() }}</td> @endif
                    <td><span class="code-tag text-nowrap" title="{{ $receipt->branch->name }}">{{ $receipt->branch->code }}</span></td>
                    <td><span>{{ $receipt->methodLabel() }}</span> <span class="cell-sub text-break">{{ $receipt->reference ?? $receipt->account?->name }}</span></td>
                    <td>
                        @if ($receipt->cancelled_at) —
                        @else
                            @foreach ($receipt->allocations as $part) <span class="cell-sub text-nowrap">{{ $part->invoice->number }}: {{ \App\Support\Money::inr($part->amount) }}</span> @endforeach
                            @if ($receipt->advance() > 0) <span class="cell-sub text-nowrap">Advance: {{ \App\Support\Money::inr($receipt->advance()) }}</span> @endif
                        @endif
                    </td>
                    <td>@include('billing.status', ['document' => $receipt])</td>
                    <td class="num"><strong class="money">{{ \App\Support\Money::inr($receipt->amount) }}</strong></td>
                    <td class="actions">
                        <a href="{{ DocumentLink::to('show', $receipt, $inside ?? null) }}" class="icon-btn-sm" title="View" aria-label="View {{ $receipt->number }}"><i class="ri-eye-line"></i></a>
                        @can('payment-receipts.download')
                            <a href="{{ DocumentLink::to('show', $receipt, $inside ?? null) }}?print=1" class="icon-btn-sm" title="Print" aria-label="Print {{ $receipt->number }}"><i class="ri-printer-line"></i></a>
                            <a href="{{ DocumentLink::to('show', $receipt, $inside ?? null) }}?download=pdf" class="icon-btn-sm" title="Download PDF" aria-label="Download {{ $receipt->number }} as PDF"><i class="ri-download-2-line"></i></a>
                        @endcan
                        @unless ($receipt->cancelled_at)
                            @can('payment-receipts.update')
                                <a href="{{ DocumentLink::to('edit', $receipt, $inside ?? null) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $receipt->number }}"><i class="ri-pencil-line"></i></a>
                            @endcan
                        @endunless
                        @include('billing.delete', ['document' => $receipt])
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="table-foot">
    <span>Showing {{ $receipts->firstItem() }}–{{ $receipts->lastItem() }} of {{ $receipts->total() }}</span>
    {{ $receipts->links('pagination::simple-bootstrap-5') }}
</div>
