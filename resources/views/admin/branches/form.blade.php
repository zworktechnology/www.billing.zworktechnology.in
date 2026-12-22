@extends('layouts.app')

@section('title', $branch->exists ? 'Edit branch' : 'New branch')
@section('subtitle', $branch->exists ? $branch->name . ' · ' . $branch->code : 'Add an office or location.')

@section('actions')
    <a href="{{ route('admin.branches.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Back to branches</a>
@endsection

@php
    $field = function (string $name) use ($branch) { return old($name, $branch->{$name}); };
@endphp

@section('content')
    <form method="POST" action="{{ $branch->exists ? route('admin.branches.update', $branch) : route('admin.branches.store') }}" enctype="multipart/form-data" data-submit-once novalidate>
        @csrf
        @if ($branch->exists) @method('PUT') @endif

        <section class="panel">
            <div class="panel__body">
                <div class="form-section">
                    <h2 class="form-section__title">Branch details</h2>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="name" class="form-label">Branch name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" maxlength="120" required autofocus
                                class="form-control @error('name') is-invalid @enderror" value="{{ $field('name') }}" placeholder="e.g. Chennai Head Office">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="code" class="form-label">Code <span class="text-danger">*</span></label>
                            <input type="text" id="code" name="code" maxlength="20" required autocapitalize="characters" spellcheck="false"
                                class="form-control text-uppercase @error('code') is-invalid @enderror" value="{{ $field('code') }}" placeholder="e.g. CHN-HO">
                            @error('code') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Short unique code.</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="gstin" class="form-label">GSTIN</label>
                            <input type="text" id="gstin" name="gstin" maxlength="20" autocapitalize="characters" spellcheck="false" autocomplete="off"
                                class="form-control text-uppercase @error('gstin') is-invalid @enderror" value="{{ $field('gstin') }}">
                            @error('gstin') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Leave blank if this branch isn't registered for GST.</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" name="email" maxlength="255" autocomplete="off"
                                class="form-control @error('email') is-invalid @enderror" value="{{ $field('email') }}">
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="phone" class="form-label">Phone</label>
                            <input type="tel" id="phone" name="phone" maxlength="15" autocomplete="off"
                                class="form-control @error('phone') is-invalid @enderror" value="{{ $field('phone') }}">
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="form-section__title">Address</h2>
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="address" class="form-label">Street address</label>
                            <input type="text" id="address" name="address" maxlength="255"
                                class="form-control @error('address') is-invalid @enderror" value="{{ $field('address') }}">
                            @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-5">
                            <label for="city" class="form-label">City</label>
                            <input type="text" id="city" name="city" maxlength="80"
                                class="form-control @error('city') is-invalid @enderror" value="{{ $field('city') }}">
                            @error('city') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="state" class="form-label">State</label>
                            <input type="text" id="state" name="state" maxlength="80"
                                class="form-control @error('state') is-invalid @enderror" value="{{ $field('state') }}">
                            @error('state') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-3">
                            <label for="pincode" class="form-label">PIN code</label>
                            <input type="text" id="pincode" name="pincode" maxlength="6" inputmode="numeric"
                                class="form-control @error('pincode') is-invalid @enderror" value="{{ $field('pincode') }}">
                            @error('pincode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h2 class="form-section__title">Signature and stamp</h2>
                    @if ($picture = app(\App\Services\Signatures::class)->dataUri($branch->signature))
                        <img src="{{ $picture }}" alt="Current signature" class="sign-preview">
                        <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="remove_signature" value="1"> <span class="form-check-label">Remove this picture</span></label>
                    @endif
                    <label for="signature" class="form-label">{{ $picture ? 'Replace picture' : 'Picture' }}</label>
                    <input type="file" id="signature" name="signature" accept="image/jpeg,image/png,image/webp" class="form-control @error('signature') is-invalid @enderror">
                    @error('signature') <div class="invalid-feedback">{{ $message }}</div> @else <div class="form-text">Printed at the end of this branch's invoices. Use one picture with the signature and stamp, cropped close, on a white or clear background.</div> @enderror
                </div>

                <div class="form-section">
                    <h2 class="form-section__title">Settings</h2>
                    <input type="hidden" name="files_gst" value="0">
                    <label class="switch form-switch p-0 mb-3">
                        <input type="checkbox" class="form-check-input ms-0" name="files_gst" value="1" role="switch" @checked($field('files_gst'))>
                        <span><strong>Files GST returns</strong><span>When off, this branch's financial years have no GST returns. Years that have ended don't change.</span></span>
                    </label>
                    <input type="hidden" name="is_active" value="0">
                    <label class="switch form-switch p-0">
                        <input type="checkbox" class="form-check-input ms-0" name="is_active" value="1" role="switch" @checked($field('is_active'))>
                        <span><strong>Active</strong><span>Inactive branches stay on record but are hidden from day-to-day use.</span></span>
                    </label>
                </div>
            </div>

            <div class="panel__foot">
                <span>Fields marked <span class="text-danger">*</span> are required.</span>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.branches.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="ri-save-3-line"></i> {{ $branch->exists ? 'Save changes' : 'Create branch' }}</button>
                </div>
            </div>
        </section>
    </form>
@endsection
