@extends('layouts.secure')

@section('title', 'Sign in')

@section('intro')
    <h1 class="secure-title">Welcome back</h1>
    <p class="secure-subtitle">Sign in to your billing workspace.</p>
@endsection

@section('content')
    <form method="POST" action="{{ route('login.attempt') }}" class="secure-form" data-submit-once novalidate>
        @csrf

        <div class="secure-field">
            <label class="secure-label" for="login">Username or email</label>
            <div class="secure-input-wrap">
                <i class="ri-user-3-line secure-input-icon" aria-hidden="true"></i>
                <input type="text" id="login" name="login" value="{{ old('login') }}"
                    class="secure-input @error('login') is-invalid @enderror"
                    autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" placeholder="name@example.com" required autofocus
                    @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
            </div>
            @error('login')
                <p class="secure-error" id="login-error" role="alert">{{ $message }}</p>
            @enderror
        </div>

        @include('auth.partials.password-input', [
            'name' => 'password',
            'id' => 'password',
            'label' => 'Password',
            'autocomplete' => 'current-password',
            'error' => $errors->first('password'),
            'placeholder' => 'Your password',
        ])

        <p class="secure-caps" data-caps hidden><i class="ri-alert-line" aria-hidden="true"></i> Caps Lock is on</p>

        <div class="secure-submit">
            <a href="{{ route('password.request') }}" class="secure-link">Forgot password?</a>
            <button type="submit" class="secure-btn">Sign in</button>
        </div>
    </form>
@endsection
