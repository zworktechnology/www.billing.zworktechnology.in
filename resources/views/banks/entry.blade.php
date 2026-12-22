@extends('layouts.app')

@php
    use App\Models\BankEntry;
    use App\Support\Money;
    $isTransfer = $type === 'transfer';
    $paysCard = $isTransfer && ! $entry->exists && $to?->isCard();
    $names = ['in' => 'money in', 'out' => 'money out', 'transfer' => 'transfer'];
    $about = [
        'in' => ['ri-arrow-down-circle-line', 'Came into an account', 'Money that came into an account.'],
        'out' => ['ri-arrow-up-circle-line', 'Left an account', 'Money that left an account.'],
        'transfer' => ['ri-arrow-left-right-line', 'Between your accounts', 'Money moved between two of your own accounts.'],
    ];
    $party = $entry; // the shared field partial reads its values from $party
    $accountUid = old('account', $account->uid);
    $branches = $accounts->flatMap->branches->push($branch)->unique('id')->sortBy('name');
    $balance = fn ($a) => $a->isCard() && $a->balance() < 0 ? Money::inr(-$a->balance()) . ' to pay on it' : Money::inr($a->balance()) . ' in it';
@endphp

@section('title', $paysCard ? 'Pay ' . $to->name : ($entry->exists ? 'Edit ' : 'Record ') . $names[$type])
@section('subtitle', $paysCard ? 'Settle the card from your bank account. This frees its limit again.' : $about[$type][2])

@push('scripts')
    <script src="{{ asset('assets/js/bank.js') }}?v=4" defer></script>
@endpush

@section('content')
    @unless ($entry->exists)
        <nav class="exp-pick exp-pick--3" aria-label="Kind of entry">
            @foreach ($types as $key => $label)
                <a href="{{ route('bank-entries.create', ['type' => $key, 'account' => $account->uid]) }}" class="{{ $type === $key ? 'is-active' : '' }}" @if ($type === $key) aria-current="page" @endif>
                    <i class="{{ $about[$key][0] }}" aria-hidden="true"></i>
                    <span><strong>{{ $label }}</strong><small>{{ $about[$key][1] }}</small></span>
                </a>
            @endforeach
        </nav>
    @endunless

    <form method="POST" action="{{ $entry->exists ? route('bank-entries.update', $entry) : route('bank-entries.store') }}" data-submit-once data-bank-form @unless ($entry->exists) data-new @endunless class="party-form entry-form" novalidate>
        @csrf
        @if ($entry->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $type }}">

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="fsec" aria-labelledby="sec-account">
            <div class="fsec__intro">
                <h2 id="sec-account">{{ $isTransfer ? 'Accounts' : 'Account' }}</h2>
                <p>{{ $isTransfer ? 'Where the money leaves, and where it arrives.' : ($type === 'in' ? 'Where the money arrived.' : 'Where the money was paid from.') }}</p>
            </div>
            <div class="panel {{ $isTransfer ? 'transfer' : 'fields' }}">
                <div class="f-2">
                    <label for="account" class="form-label">{{ $isTransfer ? 'From account' : 'Account' }} <span class="text-danger">*</span></label>
                    <select id="account" name="account" class="form-select @error('account') is-invalid @enderror">
                        @foreach ($accounts as $a)
                            <option value="{{ $a->uid }}" @selected($accountUid === $a->uid) data-note="{{ $balance($a) }}" data-balance="{{ $a->balance() }}" data-branches="{{ $a->branches->pluck('uid')->implode(' ') }}">{{ $a->name }}</option>
                        @endforeach
                    </select>
                    @error('account') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text" data-balance-note="{{ $type === 'in' ? 'in' : 'out' }}"></div>
                </div>
                @if ($isTransfer)
                    <button type="button" class="transfer__swap" data-swap title="Swap the accounts" aria-label="Swap the accounts"><i class="ri-arrow-left-right-line" aria-hidden="true"></i></button>
                    <div>
                        <label for="to_account" class="form-label">To account <span class="text-danger">*</span></label>
                        <select id="to_account" name="to_account" data-placeholder="Choose an account" class="form-select @error('to_account') is-invalid @enderror">
                            <option value="">Choose an account</option>
                            @foreach ($accounts as $a)
                                <option value="{{ $a->uid }}" @selected(old('to_account', $to?->uid) === $a->uid) @if ($cards->has($a->id)) data-due="{{ $cards[$a->id]->due }}" data-owed="{{ $cards[$a->id]->owed }}" @endif data-note="{{ $balance($a) }}" data-balance="{{ $a->balance() }}">{{ $a->name }}</option>
                            @endforeach
                        </select>
                        @error('to_account') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text" data-balance-note="in"></div>
                        @if ($cards->isNotEmpty())
                            <div class="pay-card" data-pay-card hidden>
                                <button type="button" class="btn btn-outline btn-sm" data-pay="due">Pay the bill, <span></span></button>
                                <button type="button" class="btn btn-outline btn-sm" data-pay="owed">Pay all that is owed, <span></span></button>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="f-2">
                        <label for="branch" class="form-label">Branch <span class="text-danger">*</span></label>
                        <select id="branch" name="branch" class="form-select @error('branch') is-invalid @enderror" data-keep="{{ $entry->exists ? $account->uid . ' ' . $branch->uid : '' }}">
                            @foreach ($branches as $b)
                                <option value="{{ $b->uid }}" @selected(old('branch', $branch->uid) === $b->uid)>{{ $b->name }}</option>
                            @endforeach
                        </select>
                        @error('branch') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-details">
            <div class="fsec__intro">
                <h2 id="sec-details">{{ $isTransfer ? 'Transfer details' : 'Payment details' }}</h2>
                <p>{{ $isTransfer ? 'It is added to both accounts. It counts as neither income nor spending.' : 'The balance changes when you save.' }}</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'amount', 'label' => 'Amount', 'required' => true, 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal"' . ($entry->exists ? '' : ' autofocus')])
                @include('parties.field', ['name' => 'entry_date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'value' => $entry->entry_date->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                @unless ($isTransfer)
                    <div class="f-2">
                        <label for="category" class="form-label">What for <span class="text-danger">*</span></label>
                        <select id="category" name="category" data-placeholder="Choose one" class="form-select @error('category') is-invalid @enderror">
                            <option value="">Choose one</option>
                            @foreach (BankEntry::CATEGORIES[$type] as $key => $label)
                                <option value="{{ $key }}" @selected(old('category', $entry->category) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($type === 'out' && ! $entry->exists)
                            @can('expenses.create') <div class="form-text">Is it an expense? <a href="{{ route('expenses.create') }}">Record it in Expenses</a>, and it is added here by itself.</div> @endcan
                        @endif
                        @if ($type === 'in' && ! $entry->exists)
                            @can('payment-receipts.create') <div class="form-text">Is a customer paying an invoice? <a href="{{ route('payment-receipts.create') }}">Make a payment receipt</a>, which is added here by itself.</div> @endcan
                        @endif
                    </div>
                    @include('parties.field', ['name' => 'person', 'label' => $type === 'in' ? 'Received from' : 'Paid to', 'attrs' => 'maxlength="160"'])
                @endunless

                <div class="f-2">
                    <label for="method" class="form-label">Paid by</label>
                    <select id="method" name="method" class="form-select @error('method') is-invalid @enderror">
                        <option value="">Not stated</option>
                        @foreach (BankEntry::METHODS as $key => $label)
                            <option value="{{ $key }}" @selected(old('method', $entry->method) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('method') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'reference', 'label' => 'Reference number', 'attrs' => 'maxlength="80" placeholder="UTR, UPI or cheque number"'])
                @include('parties.field', ['name' => 'details', 'label' => 'Details', 'size' => 'f-1', 'attrs' => 'maxlength="255"'])
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ route('banks.show', $account) }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $entry->exists ? 'Save changes' : ($isTransfer ? 'Save transfer' : 'Save entry') }}</button>
            </div>
        </div>
    </form>
@endsection
