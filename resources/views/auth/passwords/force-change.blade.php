@extends('layouts.secure')

@section('title', 'Set your password')

@section('intro')
    <div class="secure-badge" aria-hidden="true"><i class="ri-key-2-line"></i></div>

    <h1 class="secure-title">Set your own password</h1>
    <p class="secure-subtitle">
        Hi {{ auth()->user()->name }}, your account was created with a temporary password.
        Replace it with one only you know before continuing.
    </p>
@endsection

@section('content')
    <form method="POST" action="{{ route('account.password.update') }}" class="secure-form" data-submit-once novalidate>
        @csrf
        @method('PUT')

        @include('auth.partials.password-input', [
            'name' => 'current_password',
            'id' => 'current_password',
            'label' => 'Temporary password',
            'autocomplete' => 'current-password',
            'error' => $errors->password->first('current_password'),
            'autofocus' => true,
        ])

        @include('auth.partials.password-input', [
            'name' => 'password',
            'id' => 'password',
            'label' => 'New password',
            'autocomplete' => 'new-password',
            'error' => $errors->password->first('password'),
            'meter' => true,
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
            <span>Save and continue</span><i class="ri-arrow-right-line" aria-hidden="true"></i>
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-3">
        @csrf
        <button type="submit" class="secure-link-btn secure-link-btn--muted"><i class="ri-logout-box-r-line"></i> Sign out</button>
    </form>
@endsection
