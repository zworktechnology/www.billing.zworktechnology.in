@extends('layouts.app')

@use('App\Models\Domain')

@section('title', $domain->exists ? 'Edit ' . $domain->name : 'New domain')
@section('subtitle', $branch->name)

@php
    $party = $domain; // the shared field partial reads its values from $party
    $customer = old('customer', $domain->party?->uid);
@endphp

@section('content')
    <form method="POST" action="{{ $domain->exists ? route('domains.update', $domain) : route('domains.store') }}" data-submit-once class="party-form" novalidate>
        @csrf
        @if ($domain->exists) @method('PUT') @else <input type="hidden" name="branch" value="{{ $branch->uid }}"> @endif

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red.</div> @endif

        <section class="fsec" aria-labelledby="sec-customer">
            <div class="fsec__intro">
                <h2 id="sec-customer">Customer</h2>
                <p>Who you send the bill to.</p>
            </div>
            <div class="panel fields">
                <div class="f-2">
                    <label for="customer" class="form-label">Customer <span class="text-danger">*</span></label>
                    <select id="customer" name="customer" data-placeholder="Choose a customer" data-search-hint="Name, code or mobile" data-empty="No customer found" class="form-select @error('customer') is-invalid @enderror">
                        <option value="">Choose a customer</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->uid }}" data-note="{{ implode(' · ', array_filter([$c->code(), $c->city, $c->mobile])) }}" data-search="{{ $c->name }}" @selected($customer === $c->uid)>{{ $c->displayName() }}</option>
                        @endforeach
                    </select>
                    @error('customer') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'name', 'label' => 'Domain or website name', 'required' => true, 'help' => 'Also when the customer buys only the server from you.', 'attrs' => 'maxlength="150" spellcheck="false" autocapitalize="off" placeholder="example.com"'])
            </div>
        </section>

        @foreach (Domain::SERVICES as $service => $name)
            <section class="fsec" aria-labelledby="sec-{{ $service }}">
                <div class="fsec__intro">
                    <h2 id="sec-{{ $service }}">{{ $name }} renewal</h2>
                    <p>Day and month, every year. Leave it empty if the customer doesn't buy the {{ $service }} from you.</p>
                </div>
                <div class="panel fields">
                    <div class="f-2">
                        <label for="{{ $service }}_day" class="form-label">Day</label>
                        <select id="{{ $service }}_day" name="{{ $service }}_day" class="form-select @error($service . '_day') is-invalid @enderror">
                            <option value="">No {{ $service }}</option>
                            @foreach (range(1, 31) as $day) <option value="{{ $day }}" @selected((int) old($service . '_day', $domain->{$service . '_day'}) === $day)>{{ $day }}</option> @endforeach
                        </select>
                        @error($service . '_day') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="f-2">
                        <label for="{{ $service }}_month" class="form-label">Month</label>
                        <select id="{{ $service }}_month" name="{{ $service }}_month" class="form-select @error($service . '_month') is-invalid @enderror">
                            <option value="">No {{ $service }}</option>
                            @foreach (range(1, 12) as $month) <option value="{{ $month }}" @selected((int) old($service . '_month', $domain->{$service . '_month'}) === $month)>{{ \Carbon\CarbonImmutable::create(2026, $month)->format('F') }}</option> @endforeach
                        </select>
                        @error($service . '_month') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    @if ($service === 'server') @error('services') <div class="f-1 invalid-feedback d-block mt-0">{{ $message }}</div> @enderror @endif
                </div>
            </section>
        @endforeach

        <section class="fsec" aria-labelledby="sec-other">
            <div class="fsec__intro">
                <h2 id="sec-other">Other info</h2>
                <p>Only your team sees this.</p>
            </div>
            <div class="panel fields">
                <div class="f-1">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-control @error('notes') is-invalid @enderror" placeholder="Where it is registered, the server plan. No passwords.">{{ old('notes', $domain->notes) }}</textarea>
                    @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @if ($domain->exists)
                    <div class="f-1">
                        <input type="hidden" name="is_active" value="0">
                        <label class="switch form-switch p-0">
                            <input type="checkbox" class="form-check-input ms-0" name="is_active" value="1" role="switch" @checked(old('is_active', $domain->is_active))>
                            <span><strong>Remind me</strong><span>Turn off when the customer stops renewing with you.</span></span>
                        </label>
                    </div>
                @endif
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ $domain->exists ? route('domains.show', $domain) : route('domains.index') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $domain->exists ? 'Save changes' : 'Add domain' }}</button>
            </div>
        </div>
    </form>
@endsection
