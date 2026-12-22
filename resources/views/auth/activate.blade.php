@extends('layouts.secure')

@section('title', 'Activate your account')

@section('intro')
    <div class="secure-badge secure-badge--ok" aria-hidden="true"><i class="ri-user-follow-line"></i></div>

    <h1 class="secure-title">Welcome, {{ \Illuminate\Support\Str::of($user->name)->before(' ') }}</h1>
    <p class="secure-subtitle">Choose a password to activate your account.</p>
@endsection

@section('content')
    <dl class="secure-facts">
        <div><dt>Name</dt><dd>{{ $user->name }}</dd></div>
        <div><dt>Username</dt><dd><strong>{{ $user->username }}</strong></dd></div>
        <div><dt>WhatsApp</dt><dd>{{ $mobile }}</dd></div>
    </dl>

    <form method="POST" action="{{ route('activation.store', $token) }}" class="secure-form" data-submit-once novalidate>
        @csrf
        {{-- Lets password managers save the password against the right username. --}}
        <input type="text" name="username" value="{{ $user->username }}" autocomplete="username" hidden readonly>

        @include('auth.partials.password-input', [
            'name' => 'password', 'id' => 'password', 'label' => 'Password',
            'autocomplete' => 'new-password', 'error' => $errors->first('password'), 'meter' => true, 'autofocus' => true,
        ])

        @include('auth.partials.password-input', [
            'name' => 'password_confirmation', 'id' => 'password_confirmation', 'label' => 'Confirm password',
            'autocomplete' => 'new-password', 'error' => null, 'match' => 'password',
        ])

        <button type="submit" class="secure-btn">
            <span>Activate my account</span><i class="ri-check-line" aria-hidden="true"></i>
        </button>
    </form>

    <p class="secure-note">
        <i class="ri-time-line"></i> This link works once and expires {{ $expires->diffForHumans() }}.
        After this, you'll sign in with your password and a code.
    </p>
@endsection
