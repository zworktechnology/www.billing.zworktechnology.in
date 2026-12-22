@extends('layouts.secure')

@section('title', 'Choose a new password')

@section('intro')
    <div class="secure-badge secure-badge--ok" aria-hidden="true"><i class="ri-shield-check-line"></i></div>

    <h1 class="secure-title">Choose a new password</h1>
    <p class="secure-subtitle">Code verified. Saving a new password signs you out on every device.</p>
@endsection

@section('content')
    <form method="POST" action="{{ route('password.update') }}" class="secure-form" data-submit-once novalidate>
        @csrf

        @include('auth.partials.password-input', [
            'name' => 'password',
            'id' => 'password',
            'label' => 'New password',
            'autocomplete' => 'new-password',
            'error' => $errors->first('password'),
            'meter' => true,
            'autofocus' => true,
        ])

        @include('auth.partials.password-input', [
            'name' => 'password_confirmation',
            'id' => 'password_confirmation',
            'label' => 'Confirm new password',
            'autocomplete' => 'new-password',
            'error' => null,
            'match' => 'password',
        ])

        <button type="submit" class="secure-btn">
            <span>Save new password</span><i class="ri-check-line" aria-hidden="true"></i>
        </button>
    </form>

    <form method="POST" action="{{ route('password.cancel') }}" class="mt-3">
        @csrf
        <button type="submit" class="secure-link-btn secure-link-btn--muted">Cancel</button>
    </form>
@endsection
