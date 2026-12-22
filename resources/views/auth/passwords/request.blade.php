@extends('layouts.secure')

@section('title', 'Forgot password')

@section('intro')
    <a href="{{ route('login') }}" class="secure-back"><i class="ri-arrow-left-line"></i> Back to sign in</a>

    <h1 class="secure-title">Forgot your password?</h1>
    <p class="secure-subtitle">Enter your username, email or registered mobile number. We'll send a reset code to your WhatsApp.</p>
@endsection

@section('content')
    <form method="POST" action="{{ route('password.send') }}" class="secure-form" data-submit-once novalidate>
        @csrf

        <div class="secure-field">
            <label class="secure-label" for="login">Username, email or mobile</label>
            <div class="secure-input-wrap">
                <i class="ri-account-circle-line secure-input-icon" aria-hidden="true"></i>
                <input type="text" id="login" name="login" value="{{ old('login') }}"
                    class="secure-input @error('login') is-invalid @enderror"
                    autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required autofocus
                    @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
            </div>
            @error('login')
                <p class="secure-error" id="login-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="secure-btn">
            <span>Send reset code</span><i class="ri-whatsapp-line" aria-hidden="true"></i>
        </button>
    </form>
@endsection
