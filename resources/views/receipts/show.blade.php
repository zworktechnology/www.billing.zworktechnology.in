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
                <dl class="fy-facts">
                    @foreach ($receipt->allocations as $part)
                        <div><dt>@if ($part->invoice && ! $part->invoice->trashed() && auth()->user()->can($part->invoice::MODULE . '.view')) <a href="{{ DocumentLink::to('show', $part->invoice) }}">{{ $part->invoice->number }}</a> @else {{ $part->label() }} @endif</dt><dd>{{ Money::inr($part->amount) }}</dd></div>
                    @endforeach
                    @if ($receipt->advance() > 0) <div><dt>Kept as advance</dt><dd>{{ Money::inr($receipt->advance()) }}</dd></div> @endif
                    @if ($receipt->cancelled_at && $receipt->allocations->isEmpty()) <div><dt>No invoice</dt><dd>—</dd></div> @endif
                </dl>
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
