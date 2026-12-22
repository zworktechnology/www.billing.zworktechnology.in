@extends('layouts.app')

@section('title', $year->exists ? 'Edit financial year' : 'New financial year')
@section('subtitle', $year->exists ? $branch->name . ' · ' . $year->code : 'For ' . $branch->name . '. To add it for another branch, switch branch first.')

@section('actions')
    <a href="{{ route('admin.financial-years.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All years</a>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/financial-year.js') }}?v=6" defer></script>
@endpush

@php
    $field = fn (string $name) => old($name, $year->{$name} instanceof \DateTimeInterface ? $year->{$name}->format('Y-m-d') : $year->{$name});
@endphp

@section('content')
    <form method="POST" action="{{ $year->exists ? route('admin.financial-years.update', $year) : route('admin.financial-years.store') }}"
        data-submit-once data-fy-form novalidate>
        @csrf
        @if ($year->exists) @method('PUT') @else <input type="hidden" name="branch" value="{{ $branch->uid }}"> @endif

        <section class="panel">
            <div class="panel__body">
                <div class="form-section">
                    <h2 class="form-section__title">Year</h2>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="starts_on" class="form-label">Start date <span class="text-danger">*</span></label>
                            <input type="date" id="starts_on" name="starts_on" required min="2017-04-01"
                                class="form-control @error('starts_on') is-invalid @enderror" value="{{ $field('starts_on') }}">
                            @error('starts_on') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">1 April, or later if the business started mid-year.</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="ends_on" class="form-label">End date <span class="text-danger">*</span></label>
                            <input type="date" id="ends_on" name="ends_on" required
                                class="form-control @error('ends_on') is-invalid @enderror" value="{{ $field('ends_on') }}">
                            @error('ends_on') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Always 31 March.</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="code" class="form-label">FY code <span class="text-danger">*</span></label>
                            <input type="text" id="code" name="code" maxlength="10" required autocapitalize="characters" spellcheck="false"
                                class="form-control text-uppercase @error('code') is-invalid @enderror" value="{{ $field('code') }}" placeholder="e.g. 2026-27">
                            @error('code') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Short name for this year.</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="form-section__title">GST filing</h2>
                    <input type="hidden" name="files_gst" value="0">
                    <label class="switch form-switch p-0">
                        <input type="checkbox" class="form-check-input ms-0" name="files_gst" value="1" role="switch" @checked($field('files_gst'))>
                        <span><strong>Files GST returns</strong><span>Turn this off if {{ $branch->name }} doesn't file GST for this year.</span></span>
                    </label>
                    <div class="row g-3 mt-1" data-gst-only>
                        <div class="col-md-4">
                            <label for="gst_scheme" class="form-label">GST scheme <span class="text-danger">*</span></label>
                            <select id="gst_scheme" name="gst_scheme" class="form-select @error('gst_scheme') is-invalid @enderror">
                                @foreach (\App\Models\FinancialYear::SCHEMES as $key => $label)
                                    <option value="{{ $key }}" @selected($field('gst_scheme') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('gst_scheme') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Most businesses are Regular.</div> @enderror
                        </div>
                        <div class="col-md-4" data-regular-only>
                            <label for="gst_filing" class="form-label">Returns filed <span class="text-danger">*</span></label>
                            <select id="gst_filing" name="gst_filing" class="form-select @error('gst_filing') is-invalid @enderror">
                                @foreach (\App\Models\FinancialYear::FILINGS as $key => $label)
                                    <option value="{{ $key }}" @selected($field('gst_filing') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('gst_filing') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Quarterly is allowed up to ₹5 crore turnover.</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="previous_turnover" class="form-label">Previous year's turnover (₹)</label>
                            <input type="text" id="previous_turnover" name="previous_turnover" inputmode="decimal" maxlength="20" autocomplete="off"
                                class="form-control @error('previous_turnover') is-invalid @enderror" value="{{ $field('previous_turnover') }}">
                            @error('previous_turnover') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Total sales on your PAN, without GST.</div> @enderror
                        </div>
                        <div class="col-md-4" data-regular-only>
                            <label for="lut_arn" class="form-label">LUT number (ARN)</label>
                            <input type="text" id="lut_arn" name="lut_arn" maxlength="15" autocapitalize="characters" spellcheck="false" autocomplete="off"
                                class="form-control text-uppercase @error('lut_arn') is-invalid @enderror" value="{{ $field('lut_arn') }}">
                            @error('lut_arn') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">For billing clients abroad without GST. Renewed every year.</div> @enderror
                        </div>
                        <div class="col-md-8 d-flex align-items-center" data-regular-only>
                            <input type="hidden" name="e_invoicing" value="0">
                            <label class="switch form-switch p-0">
                                <input type="checkbox" class="form-check-input ms-0" name="e_invoicing" value="1" role="switch" @checked($field('e_invoicing'))>
                                <span><strong>E-invoicing applies</strong><span>Needed if turnover passed ₹5 crore in any year since 2017-18.</span></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="form-section__title mb-1">Document numbers</h2>
                    <p class="form-text mt-0 mb-3">Each type has its own code and starts from 001 every month. Use 1 or 2 letters or digits, different for every type and branch.</p>
                    <div class="fy-numbers" data-fy-numbers data-today="{{ today()->format('Y-m-d') }}">
                        @foreach (\App\Models\FinancialYear::DOCUMENTS as $type => $document)
                            @php $name = "{$type}_code"; @endphp
                            <div @if ($type === 'tax') data-gst-only @endif>
                                <label for="{{ $name }}" class="form-label">{{ $document['label'] }} <span class="text-danger">*</span></label>
                                <input type="text" id="{{ $name }}" name="{{ $name }}" maxlength="2" required autocapitalize="characters" autocomplete="off" spellcheck="false" data-fy-code
                                    class="form-control text-uppercase @error($name) is-invalid @enderror" value="{{ $field($name) }}" aria-describedby="{{ $name }}-help">
                                <div id="{{ $name }}-help">
                                    @error($name) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    <div class="form-text">First number <output class="fy-preview" for="starts_on ends_on {{ $name }}">{{ $year->sampleNumber($type) }}</output></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="panel__foot">
                <span>Fields marked <span class="text-danger">*</span> are required.</span>
                <div class="d-flex gap-2">
                    <a href="{{ $year->exists ? route('admin.financial-years.show', $year) : route('admin.financial-years.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="ri-save-3-line"></i> {{ $year->exists ? 'Save changes' : 'Add year' }}</button>
                </div>
            </div>
        </section>
    </form>
@endsection
