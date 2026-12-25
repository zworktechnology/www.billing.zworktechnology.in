@extends('layouts.app')

@section('title', $document->exists ? 'Edit ' . $document->number : 'New ' . strtolower($document::LABEL))
@section('subtitle', $document->exists ? $branch->name : 'For ' . $branch->name . '. The number is given when you save.')

@push('styles')
    <link href="{{ asset('assets/css/invoice.css') }}?v=16" rel="stylesheet">
@endpush
@push('scripts')
    <script src="{{ asset('assets/js/invoice.js') }}?v=5" defer></script>
@endpush

@php
    use App\Support\DocumentLink;
    $party = $document; // the shared field partial reads its values from $party
    $withTax = $document::taxed() ?? (bool) old('with_tax', $document->with_tax);
    [$deadline, $deadlineLabel] = $document::DEADLINE;
    $lines = old('items') ?: ($document->items->isNotEmpty() ? $document->items->toArray() : [['hsn' => config('invoice.hsn')]]);
    $customer = old('customer', $document->party?->uid ?? DocumentLink::customer()?->uid);
    $account = old('bank_account', $document->exists || $source ? $accounts->firstWhere('id', $document->bank_account_id)?->uid : $accounts->first()?->uid);
@endphp

@include('billing.inside')

@section('content')
    <form method="POST" action="{{ $document->exists ? DocumentLink::to('update', $document) : DocumentLink::to('store', $document) }}" data-submit-once data-invoice-form data-taxed="{{ $withTax ? 1 : 0 }}" @if (! $document->exists) data-new @endif class="party-form" novalidate>
        @csrf
        @if ($document->exists) @method('PUT') @else <input type="hidden" name="branch" value="{{ $branch->uid }}"> @endif
        @if ($source)
            <input type="hidden" name="from" value="{{ $source->uid }}">
            <div class="alert inv-source">Copied from {{ $source->number }} ({{ \App\Support\Money::inr($source->net) }}). Check it, then create the invoice.
                @if ($withTax && ! $source->with_tax) <strong>The proforma had no GST, so GST is now added and the total is higher.</strong>
                @elseif (! $withTax && $source->with_tax) <strong>The proforma had GST, which is left out here, so the total is lower.</strong> @endif
            </div>
        @endif

        @if ($domain)
            <input type="hidden" name="domain" value="{{ $domain->uid }}">
            @foreach ($renew as $service => $day) <input type="hidden" name="renew[{{ $service }}]" value="{{ $day->format('Y-m-d') }}"> @endforeach
            <div class="alert inv-source">For the {{ strtolower(\App\Models\Domain::names(array_keys($renew))) }} renewal of <strong>{{ $domain->name }}</strong>. When you create this bill, the reminder goes away until next year.</div>
            @error('renew') <div class="alert alert-danger">{{ $message }}</div> @enderror
        @endif

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="panel inv-panel" aria-labelledby="sec-invoice">
            <h2 id="sec-invoice">Invoice details</h2>
            <div class="fields">
                @if ($document::taxed() === null)
                <div class="f-1">
                    <div class="choice-grid inv-types" role="radiogroup" aria-label="Type of proforma invoice">
                        <label class="choice {{ $canTax ? '' : 'is-locked' }}">
                            <input type="radio" name="with_tax" value="1" @checked($withTax) @disabled(! $canTax && ! $withTax)>
                            <span><strong>With GST</strong><small>{{ $canTax ? 'GST is added to each item.' : $branch->name . " can't charge GST." }}</small></span>
                        </label>
                        <label class="choice">
                            <input type="radio" name="with_tax" value="0" @checked(! $withTax)>
                            <span><strong>Without GST</strong><small>No tax, HSN or GSTIN on the invoice.</small></span>
                        </label>
                    </div>
                    @error('with_tax') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                @endif
                <div class="f-2">
                    <label for="customer" class="form-label">Customer <span class="text-danger">*</span></label>
                    <select id="customer" name="customer" data-placeholder="Choose a customer" data-search-hint="Name, code, mobile or GSTIN" data-empty="No customer found" class="form-select @error('customer') is-invalid @enderror">
                        <option value="">Choose a customer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->uid }}" data-interstate="{{ \App\Models\SalesDocument::isInterstate($branch, $c) ? 1 : 0 }}" data-days="{{ $c->payment_days }}" data-note="{{ implode(' · ', array_filter([$c->code(), $c->city, $c->mobile])) }}" data-search="{{ $c->name }} {{ $c->gstin }}" @selected($customer === $c->uid)>{{ $c->displayName() }}</option>
                        @endforeach
                    </select>
                    @error('customer') <div class="invalid-feedback">{{ $message }}</div>
                    @else
                        @if ($customers->isEmpty()) <div class="form-text">{{ $branch->name }} has no customers yet. @can('customers.create') <a href="{{ route('customers.create') }}">Add one</a> @endcan</div> @endif
                    @enderror
                </div>
                @include('parties.field', ['name' => 'invoice_date', 'label' => 'Invoice date', 'type' => 'date', 'required' => true, 'size' => 'f-4', 'value' => $document->invoice_date->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                @include('parties.field', ['name' => $deadline, 'label' => $deadlineLabel, 'type' => 'date', 'size' => 'f-4', 'value' => $document->deadline()?->format('Y-m-d')])
            </div>
        </section>

        <section class="panel inv-panel" aria-labelledby="sec-items">
            <h2 id="sec-items">Items</h2>
            @error('items') <div class="invalid-feedback d-block px-4">{{ $message }}</div> @enderror
            <div class="lines" data-lines>
                <div class="lines__head" aria-hidden="true"><span>Particulars</span><span data-tax-only>HSN / SAC</span><span class="lines__num">Quantity</span><span>Unit</span><span class="lines__num">Unit cost (₹)</span><span data-tax-only>GST</span><span class="lines__num">Amount</span><span></span></div>
                @foreach ($lines as $i => $item) @include('billing.line') @endforeach
            </div>
            <template data-line-template>@include('billing.line', ['i' => '__i__', 'item' => ['hsn' => config('invoice.hsn')]])</template>

            <div class="inv-sum">
                <button type="button" class="btn btn-outline" data-add-line><i class="ri-add-line"></i> Add item</button>
                <dl>
                    <div><dt>Amount<span data-tax-only> without GST</span></dt><dd class="money" data-sum="amount">₹0.00</dd></div>
                    <div data-tax-only data-local><dt>CGST</dt><dd class="money" data-sum="half">₹0.00</dd></div>
                    <div data-tax-only data-local><dt>SGST</dt><dd class="money" data-sum="half">₹0.00</dd></div>
                    <div data-tax-only data-interstate><dt>IGST</dt><dd class="money" data-sum="tax">₹0.00</dd></div>
                    <div>
                        <dt><label for="discount">Discount</label></dt>
                        <dd><div class="input-group"><span class="input-group-text">₹</span><input type="text" id="discount" name="discount" maxlength="16" inputmode="decimal" autocomplete="off" class="form-control lines__num @error('discount') is-invalid @enderror" value="{{ old('discount', (float) $document->discount ?: '') }}" placeholder="0.00"></div></dd>
                    </div>
                    @error('discount') <p class="lines__error">{{ $message }}</p> @enderror
                    <div><dt>Round off</dt><dd class="money" data-sum="round_off">₹0.00</dd></div>
                    <div class="inv-sum__net"><dt>{{ $document::taxed() === null ? 'Net pay' : 'Total' }}</dt><dd class="money" data-sum="net" aria-live="polite">₹0.00</dd></div>
                </dl>
            </div>
        </section>

        <section class="panel inv-panel" aria-labelledby="sec-other">
            <h2 id="sec-other">Payment and message</h2>
            <div class="fields">
                <div class="f-1">
                    <label for="bank_account" class="form-label">Bank account to print</label>
                    <select id="bank_account" name="bank_account" class="form-select @error('bank_account') is-invalid @enderror">
                        <option value="">No bank details</option>
                        @foreach ($accounts as $a) <option value="{{ $a->uid }}" @selected($account === $a->uid)>{{ $a->name }} {{ $a->maskedNumber() }}</option> @endforeach
                    </select>
                    @error('bank_account') <div class="invalid-feedback">{{ $message }}</div>
                    @else
                        <div class="form-text">{{ $accounts->isEmpty() ? $branch->name . ' has no bank account yet. Add one under Bank accounts to print it here.' : 'If it has a UPI ID, a QR code with the amount is printed too.' }}</div>
                    @enderror
                </div>
                <div class="f-2">
                    <label for="message" class="form-label">Acknowledgment</label>
                    <textarea id="message" name="message" rows="4" maxlength="1000" class="form-control @error('message') is-invalid @enderror">{{ old('message', $document->message) }}</textarea>
                    @error('message') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Printed at the end of the invoice.</div> @enderror
                </div>
                <div class="f-2">
                    <label for="notes" class="form-label">Private notes</label>
                    <textarea id="notes" name="notes" rows="4" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $document->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Only your team sees this.</div> @enderror
                </div>
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ $document->exists ? DocumentLink::to('show', $document) : DocumentLink::to('index', $document) }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $document->exists ? 'Save changes' : 'Create invoice' }}</button>
            </div>
        </div>
    </form>
@endsection
