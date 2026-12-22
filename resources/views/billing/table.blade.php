{{-- Takes $documents (a page of one type), $showCustomer and, in a customer's page, that customer as $inside. --}}
@use('App\Support\DocumentLink')
<div class="table-responsive">
    <table class="data-table data-table--tight">
        <thead>
            <tr>
                <th scope="col">Number</th>
                @if ($bill = $documents->first() instanceof \App\Models\Invoice) <th scope="col">Project code</th> @endif
                <th scope="col">Date</th>
                @if ($showCustomer) <th scope="col">Customer</th> @endif
                <th scope="col">Branch</th>
                @if ($gst = $documents->first()::taxed() === null) <th scope="col">GST</th> @endif
                <th scope="col">Status</th>
                <th scope="col" class="num">{{ $bill ? 'Total' : 'Net pay' }}</th>
                @if ($bill) <th scope="col" class="num">Balance</th> @endif
                <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($documents as $document)
                <tr>
                    <td class="text-nowrap"><a href="{{ DocumentLink::to('show', $document, $inside ?? null) }}" class="cell-title">{{ $document->number }}</a></td>
                    @if ($bill) <td class="text-nowrap"><strong>{{ $document->projectCode() }}</strong></td> @endif
                    <td class="text-nowrap">{{ $document->invoice_date->format('d M Y') }}</td>
                    @if ($showCustomer) <td>{{ $document->party->displayName() }}</td> @endif
                    <td><span class="code-tag text-nowrap" title="{{ $document->branch->name }}">{{ $document->branch->code }}</span></td>
                    @if ($gst) <td class="text-nowrap">{{ $document->with_tax ? 'With GST' : 'Without GST' }}</td> @endif
                    <td>@include('billing.status')</td>
                    <td class="num"><strong class="money">{{ \App\Support\Money::inr($document->net) }}</strong></td>
                    @if ($bill) <td class="num money">{{ $document->cancelled_at ? '—' : \App\Support\Money::inr($document->balance()) }}</td> @endif
                    <td class="actions">
                        <a href="{{ DocumentLink::to('show', $document, $inside ?? null) }}" class="icon-btn-sm" title="View" aria-label="View {{ $document->number }}"><i class="ri-eye-line"></i></a>
                        @can($document::MODULE . '.download')
                            <a href="{{ DocumentLink::to('show', $document, $inside ?? null) }}?print=1" class="icon-btn-sm" title="Print" aria-label="Print {{ $document->number }}"><i class="ri-printer-line"></i></a>
                            <a href="{{ DocumentLink::to('show', $document, $inside ?? null) }}?download=pdf" class="icon-btn-sm" title="Download PDF" aria-label="Download {{ $document->number }} as PDF"><i class="ri-download-2-line"></i></a>
                        @endcan
                        @if (! $document->cancelled_at && ! $document->invoice())
                            @can($document::MODULE . '.update')
                                <a href="{{ DocumentLink::to('edit', $document, $inside ?? null) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $document->number }}"><i class="ri-pencil-line"></i></a>
                            @endcan
                        @endif
                        @include('billing.delete')
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="table-foot">
    <span>Showing {{ $documents->firstItem() }}–{{ $documents->lastItem() }} of {{ $documents->total() }}</span>
    {{ $documents->links('pagination::simple-bootstrap-5') }}
</div>
