@extends('layouts.app')

@php($party = $filing) {{-- the shared field partial reads its values from $party --}}

@section('title', $return['name'] . ' for ' . $group['label'])
@section('subtitle', 'GSTIN ' . $registration->gstin . ', due ' . $return['due']->format('d M Y') . '.')

@section('content')
    <form method="POST" action="{{ route('gst.filing.store') }}" data-submit-once class="party-form" novalidate>
        @csrf
        <input type="hidden" name="branch" value="{{ $registration->key() }}">
        <input type="hidden" name="period" value="{{ $group['period'] }}">
        <input type="hidden" name="return" value="{{ $return['name'] }}">

        <section class="fsec" aria-labelledby="sec-filed">
            <div class="fsec__intro">
                <h2 id="sec-filed">{{ $filing->exists ? 'Filing details' : 'Mark as filed' }}</h2>
                <p>File the return on the GST portal first. This only keeps a record of it here.</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'filed_on', 'label' => 'Filed on', 'type' => 'date', 'required' => true, 'value' => $filing->filed_on?->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                @include('parties.field', ['name' => 'arn', 'label' => 'ARN', 'upper' => true, 'help' => '15 letters and digits, from the portal', 'attrs' => 'maxlength="20"'])
                @if ($return['name'] !== 'GSTR-1')
                    @include('parties.field', ['name' => 'tax_paid', 'label' => 'Tax paid in cash', 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal"', 'value' => $filing->exists ? $filing->tax_paid : null,
                        'help' => $suggested !== null ? 'From the figures here: ' . \App\Support\Money::inr($suggested) : null])
                @endif
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ $back }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $filing->exists ? 'Save changes' : 'Mark as filed' }}</button>
            </div>
        </div>
    </form>
@endsection
