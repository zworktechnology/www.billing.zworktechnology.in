@extends('layouts.app')

@section('title', $receipt->exists ? 'Edit ' . $receipt->number : 'New payment receipt')
@section('subtitle', $receipt->exists ? 'Payment receipt of ' . $branch->name . '. The number and customer stay the same.' : 'For ' . $branch->name . '. The number is given when you save.')

@push('styles')
    <link href="{{ asset('assets/css/invoice.css') }}?v=19" rel="stylesheet">
@endpush
@push('scripts')
    <script src="{{ asset('assets/js/receipt.js') }}?v=3" defer></script>
@endpush

@php
    use App\Support\DocumentLink;
    use App\Support\Money;
    $party = $receipt; // the shared field partial reads its values from $party
    $new = ! $receipt->exists;
    $customer = $new ? old('customer', $chosen) : $receipt->party->uid;
    $account = old('account', $new ? $accounts->first()->uid : $receipt->account?->uid);
    $method = old('method', $new ? ($accounts->first()->isCash() ? 'cash' : 'upi') : $receipt->method);
    $lastDay = $new ? today() : $receipt->receipt_date->endOfMonth()->min(today());
@endphp

@include('billing.inside', ['document' => $receipt])

@section('content')
    <form method="POST" action="{{ DocumentLink::to($new ? 'store' : 'update', $receipt) }}" data-submit-once data-receipt-form @unless ($new) data-amount="{{ $receipt->amount }}" @endunless class="party-form" novalidate>
        @csrf
        @unless ($new) @method('PUT') @endunless
        <input type="hidden" name="branch" value="{{ $branch->uid }}">

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="panel inv-panel" aria-labelledby="sec-payment">
            <h2 id="sec-payment">Payment details</h2>
            <div class="fields">
                <div class="f-2">
                    @if ($new)
                    <label for="customer" class="form-label">Customer <span class="text-danger">*</span></label>
                    <select id="customer" name="customer" data-placeholder="Choose a customer" data-search-hint="Name, code, mobile or GSTIN" data-empty="No customer found" class="form-select @error('customer') is-invalid @enderror">
                        <option value="">Choose a customer</option>
                        @foreach ($customers as $c)
                            @php($due = array_sum(array_column($open[$c->uid] ?? [], 'balance')))
                            <option value="{{ $c->uid }}" data-note="{{ $c->code() }} · {{ $due ? Money::inr($due) . ' to pay' : 'Nothing to pay' }}" data-search="{{ $c->name }} {{ $c->gstin }} {{ $c->mobile }}" @selected($customer === $c->uid)>{{ $c->displayName() }}</option>
                        @endforeach
                    </select>
                    @error('customer') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @else
                    <label for="customer-name" class="form-label">Customer</label>
                    <input type="text" id="customer-name" class="form-control" value="{{ $receipt->party->displayName() }}" readonly>
                    <input type="hidden" name="customer" value="{{ $customer }}">
                    @endif
                </div>
                @include('parties.field', ['name' => 'amount', 'label' => 'Amount received', 'required' => true, 'prefix' => '₹', 'size' => 'f-4', 'attrs' => 'maxlength="20" inputmode="decimal" autocomplete="off"'])
                @include('parties.field', ['name' => 'receipt_date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'size' => 'f-4', 'value' => $receipt->receipt_date->format('Y-m-d'), 'attrs' => ($new ? '' : 'min="' . $receipt->receipt_date->startOfMonth()->format('Y-m-d') . '" ') . 'max="' . $lastDay->format('Y-m-d') . '"'])
                <div class="f-2">
                    <label for="account" class="form-label">Received in <span class="text-danger">*</span></label>
                    <select id="account" name="account" class="form-select @error('account') is-invalid @enderror">
                        @foreach ($accounts as $a)
                            <option value="{{ $a->uid }}" data-cash="{{ $a->isCash() ? 1 : 0 }}" data-note="{{ $a->maskedNumber() }}" @selected($account === $a->uid)>{{ $a->name }}</option>
                        @endforeach
                    </select>
                    @error('account') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="f-4">
                    <label for="method" class="form-label">Paid by <span class="text-danger">*</span></label>
                    <select id="method" name="method" class="form-select @error('method') is-invalid @enderror">
                        @foreach (\App\Models\BankEntry::METHODS as $key => $label)
                            <option value="{{ $key }}" @selected($method === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('method') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'reference', 'label' => 'Reference number', 'size' => 'f-4', 'attrs' => 'maxlength="80" placeholder="UTR, cheque no."'])
                <div class="f-1">
                    <label for="notes" class="form-label">Private notes</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $receipt->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </section>

        <section class="panel split" aria-labelledby="sec-split">
            <div class="panel__head">
                <div>
                    <h2 id="sec-split" class="panel__title">Where the money goes</h2>
                    <p class="split__rule">Tick the bills this payment is for. If you tick none, an old balance is paid first, then the oldest unpaid invoice.</p>
                    @error('bills') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
            </div>
            <input type="hidden" name="bills[]" value="">
            <div class="empty" data-split-empty><span>Choose a customer to see the unpaid invoices.</span></div>
            <div class="table-responsive" data-split-table hidden>
                <table class="data-table data-table--tight">
                    <thead><tr><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col" class="num">To pay</th><th scope="col" class="num">This payment</th><th scope="col" class="num">Left</th></tr></thead>
                    <tbody data-split-rows></tbody>
                    <tfoot><tr><th scope="row" colspan="2">Total</th><td class="num money" data-total="due"></td><td class="num money" data-total="paid"></td><td class="num money" data-total="left"></td></tr></tfoot>
                </table>
            </div>
            <p class="split__advance" data-split-advance aria-live="polite" hidden></p>
        </section>
        <script type="application/json" data-open-bills>@json((object) $open)</script>
        <script type="application/json" data-paid-bills>@json($new ? [] : $ticked)</script>
        <script type="application/json" data-ticked-bills>@json(array_values(array_filter((array) old('bills', $ticked))))</script>

        <div class="panel mt-3">
            <div class="form-bar panel__foot">
                <span>Fields marked <span class="text-danger">*</span> are required.</span>
                <div class="d-flex gap-2">
                    <a href="{{ DocumentLink::to($new ? 'index' : 'show', $receipt) }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">{{ $new ? 'Save receipt' : 'Save changes' }}</button>
                </div>
            </div>
        </div>
    </form>
@endsection
