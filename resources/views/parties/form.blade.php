@extends('layouts.app')

@section('title', ($party->exists ? 'Edit ' : 'New ') . $type)
@section('subtitle', $party->exists ? $party->displayName() . ' · ' . $party->code() : ($isVendor ? 'Someone you buy from.' : 'Someone you bill.'))

@section('actions')
    @if ($party->exists)
        <a href="{{ route($module . '.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All {{ $module }}</a>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/party.js') }}?v=5" defer></script>
@endpush

@php
    $gstinTypes = 'gst_treatment:' . implode(',', \App\Models\Party::WITH_GSTIN);
    $inIndia = 'gst_treatment:' . implode(',', array_diff(array_keys(\App\Models\Party::GST_TREATMENTS), ['overseas']));
    $kind = old('kind', $party->kind);
    $treatment = old('gst_treatment', $party->gst_treatment);
    $picked = (array) old('branches', $errors->any() ? [] : $selected);
@endphp

@section('content')
    <form method="POST" action="{{ $party->exists ? route($module . '.update', $party) : route($module . '.store') }}" data-submit-once data-party-form class="party-form" novalidate>
        @csrf
        @if ($party->exists) @method('PUT') @endif

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="fsec" aria-labelledby="sec-personal">
            <div class="fsec__intro">
                <h2 id="sec-personal">Personal info</h2>
                <p>Who you deal with, and how to reach them.</p>
            </div>
            <div class="panel fields">
                <div class="f-1">
                    <span class="form-label d-block" id="kind-label">{{ ucfirst($type) }} type</span>
                    <div class="kind" role="radiogroup" aria-labelledby="kind-label">
                        @foreach (['business' => ['Business', 'ri-building-2-line'], 'individual' => ['Individual', 'ri-user-3-line']] as $key => [$label, $icon])
                            <label><input type="radio" name="kind" value="{{ $key }}" class="visually-hidden" @checked($kind === $key)><span><i class="{{ $icon }}" aria-hidden="true"></i> {{ $label }}</span></label>
                        @endforeach
                    </div>
                </div>
                @include('parties.field', ['name' => 'name', 'label' => 'Contact person', 'attrs' => 'maxlength="120" data-label-individual="Full name" data-label-business="Contact person"'])
                @include('parties.field', ['name' => 'designation', 'label' => 'Designation', 'attrs' => 'maxlength="100" placeholder="e.g. Accounts Manager"', 'when' => 'kind:business'])
                @include('parties.field', ['name' => 'mobile', 'label' => 'Mobile number', 'type' => 'tel', 'size' => 'f-3', 'attrs' => 'maxlength="20"', 'prefix' => '+91', 'prefixWhen' => $inIndia, 'help' => 'Enter a mobile or an email.'])
                @include('parties.field', ['name' => 'whatsapp', 'label' => 'WhatsApp number', 'type' => 'tel', 'size' => 'f-3', 'attrs' => 'maxlength="20"', 'prefix' => '+91', 'prefixWhen' => $inIndia, 'help' => 'Only if different from mobile.'])
                @include('parties.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'size' => 'f-3', 'attrs' => 'maxlength="255" placeholder="name@company.com"'])
                @include('parties.field', ['name' => 'birth_date', 'label' => 'Birth date', 'type' => 'date', 'value' => $party->birth_date?->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                @include('parties.field', ['name' => 'wedding_date', 'label' => 'Wedding date', 'type' => 'date', 'value' => $party->wedding_date?->format('Y-m-d')])
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-business">
            <div class="fsec__intro">
                <h2 id="sec-business">Business info</h2>
                <p>Name and tax details, as they should appear on bills.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'company_name', 'label' => 'Business name', 'required' => true, 'attrs' => 'maxlength="160"', 'when' => 'kind:business'])
                <div class="f-2">
                    <label for="gst_treatment" class="form-label">GST type <span class="text-danger">*</span></label>
                    <select id="gst_treatment" name="gst_treatment" class="form-select @error('gst_treatment') is-invalid @enderror">
                        @foreach (\App\Models\Party::GST_TREATMENTS as $key => $label)
                            <option value="{{ $key }}" @selected($treatment === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('gst_treatment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'gstin', 'label' => 'GSTIN', 'required' => true, 'upper' => true, 'attrs' => 'maxlength="20" spellcheck="false" placeholder="15 characters"', 'help' => 'Fills in the PAN and state for you.', 'when' => $gstinTypes])
                @include('parties.field', ['name' => 'pan', 'label' => 'PAN', 'upper' => true, 'attrs' => 'maxlength="10" spellcheck="false" placeholder="10 characters"', 'when' => $inIndia])
                @if ($isVendor)
                    @include('parties.field', ['name' => 'udyam_number', 'label' => 'Udyam (MSME) number', 'upper' => true, 'attrs' => 'maxlength="19" spellcheck="false" placeholder="UDYAM-TN-00-0000000"', 'when' => $inIndia])
                @endif
                @include('parties.field', ['name' => 'website', 'label' => 'Website', 'attrs' => 'maxlength="255" inputmode="url" placeholder="www.company.com"'])
                @include('parties.field', ['name' => 'opening_date', 'label' => 'Business opening date', 'type' => 'date', 'value' => $party->opening_date?->format('Y-m-d'), 'when' => 'kind:business'])
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-address">
            <div class="fsec__intro">
                <h2 id="sec-address">Billing address</h2>
                <p>The state decides whether CGST + SGST or IGST applies.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'address', 'label' => 'Street address', 'size' => 'f-1', 'attrs' => 'maxlength="255" placeholder="Building, street, area"'])
                @include('parties.field', ['name' => 'country', 'label' => 'Country', 'required' => true, 'attrs' => 'maxlength="80"', 'value' => $party->isOverseas() ? $party->country : '', 'when' => 'gst_treatment:overseas'])
                @include('parties.field', ['name' => 'region', 'label' => 'State or region', 'attrs' => 'maxlength="80"', 'value' => $party->isOverseas() ? $party->state : '', 'when' => 'gst_treatment:overseas'])
                @include('parties.field', ['name' => 'city', 'label' => 'City', 'size' => 'f-3', 'attrs' => 'maxlength="80"'])
                <div class="f-3" data-when="{{ $inIndia }}">
                    <label for="state" class="form-label">State <span class="text-danger">*</span></label>
                    <select id="state" name="state" data-placeholder="Choose a state" data-search-hint="Search states" data-empty="No state found" class="form-select @error('state') is-invalid @enderror">
                        <option value="">Choose a state</option>
                        @foreach (collect(\App\Support\Gstin::STATES)->sort() as $code => $state)
                            <option value="{{ $state }}" data-code="{{ $code }}" @selected(old('state', $party->state) === $state)>{{ $state }}</option>
                        @endforeach
                    </select>
                    @error('state') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'pincode', 'label' => 'PIN code', 'size' => 'f-3', 'attrs' => 'maxlength="12"'])
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-payment">
            <div class="fsec__intro">
                <h2 id="sec-payment">Payment</h2>
                <p>{{ $isVendor ? 'When you pay them, and the TDS you deduct.' : 'When they pay you, and how much credit they get.' }}</p>
            </div>
            <div class="panel fields">
                <div class="f-3">
                    <label for="payment_days" class="form-label">Payment terms</label>
                    <select id="payment_days" name="payment_days" class="form-select @error('payment_days') is-invalid @enderror">
                        @foreach (\App\Models\Party::PAYMENT_DAYS as $days => $label)
                            <option value="{{ $days }}" @selected((int) old('payment_days', $party->payment_days) === $days)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('payment_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @unless ($isVendor)
                    @include('parties.field', ['name' => 'credit_limit', 'label' => 'Credit limit', 'size' => 'f-3', 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal" placeholder="No limit"'])
                @endunless
                @include('parties.field', ['name' => 'tds_percent', 'label' => $isVendor ? 'TDS you deduct' : 'TDS they deduct', 'size' => 'f-3', 'suffix' => '%', 'attrs' => 'maxlength="6" inputmode="decimal" placeholder="None"'] + ($isVendor ? [] : ['when' => $inIndia]))
            </div>
        </section>

        @if ($isVendor)
            <section class="fsec" aria-labelledby="sec-bank">
                <div class="fsec__intro">
                    <h2 id="sec-bank">Bank details</h2>
                    <p>Where you send their payments. The account number is stored encrypted.</p>
                </div>
                <div class="panel fields">
                    @include('parties.field', ['name' => 'bank_holder', 'label' => 'Account holder', 'attrs' => 'maxlength="120"'])
                    @include('parties.field', ['name' => 'bank_name', 'label' => 'Bank name', 'attrs' => 'maxlength="120"'])
                    @include('parties.field', ['name' => 'bank_account', 'label' => 'Account number', 'size' => 'f-3', 'attrs' => 'maxlength="40" spellcheck="false"'])
                    @include('parties.field', ['name' => 'bank_code', 'label' => 'IFSC code', 'size' => 'f-3', 'upper' => true, 'attrs' => 'maxlength="11" spellcheck="false"'])
                    @include('parties.field', ['name' => 'upi_id', 'label' => 'UPI ID', 'size' => 'f-3', 'attrs' => 'maxlength="100" spellcheck="false" placeholder="name@bank"', 'when' => $inIndia])
                </div>
            </section>
        @endif

        <section class="fsec" aria-labelledby="sec-branches">
            <div class="fsec__intro">
                <h2 id="sec-branches">Branches <span class="text-danger">*</span></h2>
                <p>Each branch you tick can {{ $isVendor ? 'buy from' : 'bill' }} this {{ $type }}.</p>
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

        @unless ($isVendor)
            @php
                $firstBill = $party->exists ? \App\Models\Bill::whereBelongsTo($party)->min('invoice_date') : null;
                $oldDate = $party->old_balance_date ?? ($firstBill ? \Carbon\CarbonImmutable::parse($firstBill)->subDay()->min(today()) : today());
                $oldPaid = $party->old_balance !== null ? round((float) $party->old_balance - $party->oldBalanceDue(), 2) : 0;
                $oldBranch = old('old_balance_branch', $party->oldBalanceBranch?->uid ?? ($selected[0] ?? null));
            @endphp
            <section class="fsec" aria-labelledby="sec-old">
                <div class="fsec__intro">
                    <h2 id="sec-old">Old balance</h2>
                    <p>What they still owe from bills made by hand, before this software. New payments go here first.</p>
                </div>
                <div class="panel fields">
                    @include('parties.field', ['name' => 'old_balance', 'label' => 'Old balance', 'size' => 'f-3', 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal" placeholder="None"', 'help' => $oldPaid > 0 ? 'Keep the full amount. ' . \App\Support\Money::inr($oldPaid) . ' of it is paid.' : null])
                    @include('parties.field', ['name' => 'old_balance_date', 'label' => 'As on', 'type' => 'date', 'size' => 'f-3', 'value' => $oldDate->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                    @if ($branches->count() > 1)
                        <div class="f-3" data-many-branches>
                            <label for="old_balance_branch" class="form-label">Owed to branch</label>
                            <select id="old_balance_branch" name="old_balance_branch" class="form-select @error('old_balance_branch') is-invalid @enderror">
                                @foreach ($branches as $branch) <option value="{{ $branch->uid }}" @selected($oldBranch === $branch->uid)>{{ $branch->name }}</option> @endforeach
                            </select>
                            @error('old_balance_branch') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endif
                </div>
            </section>
        @endunless

        <section class="fsec" aria-labelledby="sec-other">
            <div class="fsec__intro">
                <h2 id="sec-other">Other info</h2>
                <p>Only your team sees this.</p>
            </div>
            <div class="panel fields">
                <div class="f-1">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $party->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="f-1">
                    <input type="hidden" name="is_active" value="0">
                    <label class="switch form-switch p-0">
                        <input type="checkbox" class="form-check-input ms-0" name="is_active" value="1" role="switch" @checked(old('is_active', $party->is_active))>
                        <span><strong>Active</strong><span>Turn off to stop using this {{ $type }}.</span></span>
                    </label>
                </div>
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ $party->exists ? route($module . '.show', $party) : route($module . '.index') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $party->exists ? 'Save changes' : 'Add ' . $type }}</button>
            </div>
        </div>
    </form>
@endsection
