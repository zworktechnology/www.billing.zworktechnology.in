@extends('layouts.app')

@section('title', $receipt->number)
@section('subtitle', 'Payment receipt for ' . $receipt->party->displayName())

@include('billing.paper-assets')

@php
    use App\Support\DocumentLink;
    use App\Support\Money;
    $fileName = $receipt->number . ' ' . $receipt->party->displayName();
    $facts = array_filter([
        'Amount' => Money::inr($receipt->amount),
        'Date' => $receipt->receipt_date->format('d M Y'),
        'Paid by' => $receipt->methodLabel(),
        'Reference' => $receipt->reference,
        'Branch' => $receipt->branch->name,
        'Financial year' => $receipt->financialYear->code,
        'Made by' => $receipt->creator?->name,
    ]);
@endphp

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        @unless ($receipt->cancelled_at)
            @can('payment-receipts.update') <a href="{{ DocumentLink::to('edit', $receipt) }}" class="btn btn-outline"><i class="ri-pencil-line"></i> Edit</a> @endcan
        @endunless
        @can('payment-receipts.download')
            @include('billing.download')
            <button type="button" class="btn btn-primary" data-print="{{ $fileName }}"><i class="ri-printer-line"></i> Print</button>
        @endcan
    </div>
@endsection

@include('billing.inside', ['document' => $receipt])

@section('content')
    <div class="inv-view">
        <div class="paper-frame" data-paper-frame>@include('receipts.paper')</div>

        <aside class="inv-side">
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Summary</h2>@include('billing.status', ['document' => $receipt])</div>
                <dl class="fy-facts">
                    @unless (DocumentLink::customer()) <div><dt>Customer</dt><dd>@can('customers.view') <a href="{{ route('customers.show', $receipt->party) }}">{{ $receipt->party->displayName() }}</a> @else {{ $receipt->party->displayName() }} @endcan</dd></div> @endunless
                    @if ($receipt->account) <div><dt>Received in</dt><dd>@can('banks.view') <a href="{{ route('banks.show', $receipt->account) }}">{{ $receipt->account->name }}</a> @else {{ $receipt->account->name }} @endcan</dd></div> @endif
                    @foreach ($facts as $label => $value) <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach
                </dl>
            </section>

            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">{{ $receipt->cancelled_at ? 'Was used for' : 'Used for' }}</h2></div>
                <div class="panel__body">
                    <ul class="rows pay-rows">
                        @foreach ($receipt->allocations as $part)
                            <li>
                                <span class="tone tone--muted" aria-hidden="true"><i class="ri-bill-line"></i></span>
                                <div class="rows__main">@if ($part->invoice && ! $part->invoice->trashed() && auth()->user()->can($part->invoice::MODULE . '.view')) <a href="{{ DocumentLink::to('show', $part->invoice) }}" class="cell-title">{{ $part->invoice->number }}</a> @else <span class="cell-title">{{ $part->label() }}</span> @endif</div>
                                <strong class="pay-rows__sum">{{ Money::inr($part->amount) }}</strong>
                            </li>
                        @endforeach
                        @if ($receipt->advance() > 0)
                            <li>
                                <span class="tone tone--info" aria-hidden="true"><i class="ri-wallet-3-line"></i></span>
                                <div class="rows__main"><span class="cell-title">Kept as advance</span></div>
                                <strong class="pay-rows__sum">{{ Money::inr($receipt->advance()) }}</strong>
                            </li>
                        @endif
                        @if ($receipt->cancelled_at && $receipt->allocations->isEmpty()) <li class="text-muted">No invoice</li> @endif
                    </ul>
                </div>
            </section>

            @if ($receipt->notes)
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Private notes</h2></div>
                    <p class="party-notes">{{ $receipt->notes }}</p>
                </section>
            @endif

            @unless ($receipt->cancelled_at)
                @can('payment-receipts.cancel')
                    <form method="POST" action="{{ DocumentLink::to('cancel', $receipt) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn btn-danger-soft w-100" data-confirm="Mark {{ $receipt->number }} as cancelled?" data-confirm-note="Its invoices are to be paid again, and the money is taken out of the bank account. This can't be undone; record the payment again if needed." data-confirm-yes="Mark cancelled"><i class="ri-close-circle-line"></i> Cancel this receipt</button>
                    </form>
                @endcan
            @endunless
            @include('billing.delete', ['document' => $receipt, 'wide' => true])
        </aside>
    </div>
@endsection
