@extends('layouts.app')

@section('title', $document->number)
@section('subtitle', $document::LABEL . ' for ' . $document->party->displayName())

@include('billing.paper-assets')

@php
    use App\Support\Money;
    use App\Support\DocumentLink;
    $invoice = $document->invoice();
    $convert = $document instanceof \App\Models\Proforma && ! $document->cancelled_at && ! $invoice
        ? array_filter([\App\Models\TaxInvoice::class, \App\Models\NonTaxInvoice::class], fn ($model) => auth()->user()->can($model::MODULE . '.create')) : [];
    // The invoice a proforma became, or the proforma an invoice came from
    $linked = $invoice ?? ($document instanceof \App\Models\Invoice ? $document->proforma : null);
    $bill = $document instanceof \App\Models\Invoice;
    $payments = $bill ? $document->payments : collect();
    $collect = $bill && $document->balance() > 0 && auth()->user()->can('payment-receipts.create');
    $fileName = $document->number . ' ' . $document->party->displayName();
    $facts = array_filter([
        'Project code' => $document instanceof \App\Models\Invoice ? $document->projectCode() : null,
        $document::taxed() === null ? 'Net pay' : 'Total' => Money::inr($document->net),
        'Type' => $document::taxed() === null ? ($document->with_tax ? 'With GST' : 'Without GST') : null,
        'Subtotal' => $document->with_tax ? Money::inr($document->amount) : null,
        ...array_map(Money::inr(...), $document->taxes()),
        'Discount' => (float) $document->discount ? Money::inr($document->discount) : null,
        'Date' => $document->invoice_date->format('d M Y'),
        $document::DEADLINE[1] => $document->deadline()?->format('d M Y'),
        'Branch' => $document->branch->name,
        'Financial year' => $document->financialYear->code,
        'Made by' => $document->creator?->name,
    ]);
@endphp

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        @if ($document->cancelled_at)
            @can($document::MODULE . '.cancel')
                <form method="POST" action="{{ DocumentLink::to('restore', $document) }}">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-outline"><i class="ri-arrow-go-back-line"></i> Open again</button>
                </form>
            @endcan
        @elseif (! $invoice)
            @can($document::MODULE . '.update')
                <a href="{{ DocumentLink::to('edit', $document) }}" class="btn btn-outline"><i class="ri-pencil-line"></i> Edit</a>
            @endcan
        @endif
        @can($document::MODULE . '.download')
        @include('billing.download')
        <button type="button" class="btn {{ $convert || $collect ? 'btn-outline' : 'btn-primary' }}" data-print="{{ $fileName }}"><i class="ri-printer-line"></i> Print</button>
        @endcan
        @if ($collect)
            <a href="{{ DocumentLink::to('create', \App\Models\Receipt::class) }}?customer={{ $document->party->uid }}&amp;bill={{ $document->uid }}" class="btn btn-primary"><i class="ri-hand-coin-line"></i> Record payment</a>
        @endif
        @if ($convert)
            <div class="dropdown">
                <button type="button" class="btn btn-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="ri-arrow-left-right-line"></i> Convert</button>
                <div class="dropdown-menu dropdown-menu-end app-menu">
                    @foreach ($convert as $model)
                        @if ($model::taxed() && ! $canTax)
                            <span class="dropdown-item disabled" aria-disabled="true"><i class="ri-file-list-3-line"></i> Tax invoice (no GST here)</span>
                        @else
                            <a href="{{ DocumentLink::to('create', $model) }}?from={{ $document->uid }}" class="dropdown-item"><i class="{{ $model::taxed() ? 'ri-file-list-3-line' : 'ri-file-text-line' }}"></i> {{ $model::LABEL }}</a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection

@include('billing.inside')

@section('content')
    <div class="inv-view">
        <div class="paper-frame" data-paper-frame>@include('billing.paper')</div>

        <aside class="inv-side">
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Summary</h2>@include('billing.status')</div>
                <dl class="fy-facts">
                    @unless (DocumentLink::customer()) <div><dt>Customer</dt><dd>@can('customers.view') <a href="{{ route('customers.show', $document->party) }}">{{ $document->party->displayName() }}</a> @else {{ $document->party->displayName() }} @endcan</dd></div> @endunless
                    @if ($linked) <div><dt>{{ $invoice ? 'Invoice' : 'Made from' }}</dt><dd>@if (! $linked->trashed() && auth()->user()->can($linked::MODULE . '.view')) <a href="{{ DocumentLink::to('show', $linked) }}">{{ $linked->number }}</a> @else {{ $linked->number }} @endif</dd></div> @endif
                    @foreach ($facts as $label => $value) <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach
                </dl>
            </section>

            @if ($payments->isNotEmpty())
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Payments</h2></div>
                    <div class="panel__body">
                        <ul class="rows pay-rows">
                            @foreach ($payments as $payment)
                                <li>
                                    <span class="tone tone--ok" aria-hidden="true"><i class="ri-hand-coin-line"></i></span>
                                    <div class="rows__main">
                                        @can('payment-receipts.view') <a href="{{ DocumentLink::to('show', $payment->receipt) }}" class="cell-title">{{ $payment->receipt->number }}</a> @else <span class="cell-title">{{ $payment->receipt->number }}</span> @endcan
                                        <span class="cell-sub">{{ $payment->receipt->receipt_date->format('d M Y') }}, {{ $payment->receipt->methodLabel() }}</span>
                                    </div>
                                    <strong class="pay-rows__sum">{{ Money::inr($payment->amount) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                        <div class="pay-total">
                            <div class="pay-total__bar" aria-hidden="true"><span style="width: {{ min(100, round($document->received() / max((float) $document->net, 0.01) * 100, 1)) }}%"></span></div>
                            <dl>
                                <div><dt>Received</dt><dd>{{ Money::inr($document->received()) }}</dd></div>
                                <div><dt>Balance due</dt><dd>{{ Money::inr($document->balance()) }}</dd></div>
                            </dl>
                        </div>
                    </div>
                </section>
            @endif

            @if ($document->notes)
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Private notes</h2></div>
                    <p class="party-notes">{{ $document->notes }}</p>
                </section>
            @endif

            @if (! $document->cancelled_at && ! $invoice && $payments->isEmpty())
                @can($document::MODULE . '.cancel')
                    <form method="POST" action="{{ DocumentLink::to('cancel', $document) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn btn-danger-soft w-100" data-confirm="Mark {{ $document->number }} as cancelled?" data-confirm-note="It stays in the list and prints with “Cancelled” across it. You can open it again." data-confirm-yes="Mark cancelled"><i class="ri-close-circle-line"></i> Cancel this invoice</button>
                    </form>
                @endcan
            @endif
            @include('billing.delete', ['wide' => true])
        </aside>
    </div>
@endsection
