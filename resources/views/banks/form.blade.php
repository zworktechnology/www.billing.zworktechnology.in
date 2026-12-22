@extends('layouts.app')

@section('title', $account->exists ? 'Edit bank account' : 'New bank account')
@section('subtitle', $account->exists ? $account->name : 'A bank account, a credit card, or the cash you keep.')

@push('scripts')
    <script src="{{ asset('assets/js/bank.js') }}?v=4" defer></script>
@endpush

@php
    $party = $account; // the shared field partial reads its values from $party
    $picked = (array) old('branches', $errors->any() ? [] : $selected);
    $bank = 'type:current,savings,overdraft,card';
    $numbered = 'type:current,savings,overdraft';
@endphp

@section('content')
    <form method="POST" action="{{ $account->exists ? route('banks.update', $account) : route('banks.store') }}" data-submit-once data-bank-form class="party-form" novalidate>
        @csrf
        @if ($account->exists) @method('PUT') @endif

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="fsec" aria-labelledby="sec-account">
            <div class="fsec__intro">
                <h2 id="sec-account">Account</h2>
                <p>The name is what you choose from when you record money.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'name', 'label' => 'Account name', 'required' => true, 'attrs' => 'maxlength="80" placeholder="e.g. HDFC Current"'])
                <div class="f-2">
                    <label for="type" class="form-label">Account type <span class="text-danger">*</span></label>
                    <select id="type" name="type" class="form-select @error('type') is-invalid @enderror">
                        @foreach (\App\Models\BankAccount::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(old('type', $account->type) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-bank" data-when="{{ $bank }}">
            <div class="fsec__intro">
                <h2 id="sec-bank">Bank details</h2>
                <p data-when="{{ $numbered }}">The account number is stored encrypted.</p>
                <p data-when="type:card">The card number is not needed. Use the account name to tell your cards apart.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'bank_name', 'label' => 'Bank name', 'required' => true, 'attrs' => 'maxlength="120"'])
                @include('parties.field', ['name' => 'holder', 'label' => 'Account holder', 'attrs' => 'maxlength="120"'])
                @include('parties.field', ['name' => 'account_number', 'when' => $numbered, 'label' => 'Account number', 'size' => 'f-3', 'attrs' => 'maxlength="24" inputmode="numeric" spellcheck="false"'])
                @include('parties.field', ['name' => 'ifsc', 'when' => $numbered, 'label' => 'IFSC code', 'size' => 'f-3', 'upper' => true, 'attrs' => 'maxlength="11" spellcheck="false"'])
                @include('parties.field', ['name' => 'bank_branch', 'when' => $numbered, 'label' => 'Bank\'s branch', 'size' => 'f-3', 'attrs' => 'maxlength="120"'])
                @include('parties.field', ['name' => 'upi_id', 'when' => $numbered, 'label' => 'UPI ID', 'attrs' => 'maxlength="100" spellcheck="false" placeholder="name@bank"'])
                @include('parties.field', ['name' => 'upi_number', 'when' => $numbered, 'label' => 'UPI mobile number', 'attrs' => 'maxlength="15" inputmode="tel"'])
                @include('parties.field', ['name' => 'overdraft_limit', 'label' => 'Limit', 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal"', 'when' => 'type:overdraft,card'])
                <div class="f-2" data-when="type:card">
                    <label for="bill_day" class="form-label">Bill made on <span class="text-danger">*</span></label>
                    <select id="bill_day" name="bill_day" class="form-select @error('bill_day') is-invalid @enderror">
                        @foreach (range(1, 28) as $day) <option value="{{ $day }}" @selected((int) old('bill_day', $account->billDay()) === $day)>Day {{ $day }} of every month</option> @endforeach
                    </select>
                    @error('bill_day') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">With day 21, a bill has what you spent from the 21st to the 20th.</div>
                </div>
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-opening">
            <div class="fsec__intro">
                <h2 id="sec-opening">Opening balance</h2>
                <p>What was in the account at the start of this day. Everything you record after that is added to it.</p>
                <p data-when="type:overdraft,card">If you owed money that day, enter it with a minus, like -5000.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'opening_balance', 'label' => 'Balance', 'required' => true, 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal"'])
                @include('parties.field', ['name' => 'opening_date', 'label' => 'On date', 'type' => 'date', 'required' => true, 'value' => $account->opening_date?->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"', 'help' => 'You can\'t record money before this date.'])
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-branches">
            <div class="fsec__intro">
                <h2 id="sec-branches">Branches <span class="text-danger">*</span></h2>
                <p>Each branch you tick can use this account.</p>
            </div>
            <div class="panel fields">
                <div class="f-1">
                    <div class="choice-grid" role="group" aria-labelledby="sec-branches">
                        @foreach ($branches as $branch)
                            <label class="choice">
                                <input type="checkbox" name="branches[]" value="{{ $branch->uid }}" @checked(in_array($branch->uid, $picked, true))>
                                <span><strong>{{ $branch->name }}</strong><small>{{ $branch->code }}{{ $branch->is_active ? '' : ' · inactive' }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @if ($errors->hasAny(['branches', 'branches.*'])) <div class="invalid-feedback d-block">{{ $errors->first('branches') ?: $errors->first('branches.*') }}</div> @endif
                </div>
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-other">
            <div class="fsec__intro">
                <h2 id="sec-other">Other info</h2>
                <p>Only your team sees this.</p>
            </div>
            <div class="panel fields">
                <div class="f-1">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $account->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="f-1">
                    <input type="hidden" name="is_active" value="0">
                    <label class="switch form-switch p-0">
                        <input type="checkbox" class="form-check-input ms-0" name="is_active" value="1" role="switch" @checked(old('is_active', $account->is_active))>
                        <span><strong>Active</strong><span>Turn off to stop recording money in this account.</span></span>
                    </label>
                </div>
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ $account->exists ? route('banks.show', $account) : route('banks.index') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $account->exists ? 'Save changes' : 'Add account' }}</button>
            </div>
        </div>
    </form>
@endsection
