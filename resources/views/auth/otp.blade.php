@extends('layouts.secure')

@section('title', $title)

@section('intro')
    <div class="secure-badge" aria-hidden="true"><i class="{{ isset($method) ? $method->icon() : 'ri-whatsapp-line' }}"></i></div>

    <h1 class="secure-title">{{ $title }}</h1>
    <p class="secure-subtitle">
        {{ $subtitle }}
        @if ($destination)
            <strong class="secure-dest">{{ $destination }}</strong>
        @endif
    </p>
@endsection

@section('content')
    @php $recovery = isset($method) && $method === \App\Enums\SignInMethod::Recovery; @endphp

    @if (isset($methods) && count($methods) > 1)
        <form method="POST" action="{{ route('login.otp.method') }}" class="secure-methods" data-submit-once>
            @csrf
            <span class="secure-label" id="methods-label">Get your code from</span>
            <div class="secure-methods__list" role="group" aria-labelledby="methods-label">
                @foreach ($methods as $m)
                    {{-- The current one stays clickable until its code has really been sent. --}}
                    <button type="submit" name="method" value="{{ $m->value }}" class="{{ $m === $method ? 'is-active' : '' }}"
                        @if ($m === $method) aria-current="true" @endif @disabled($m === $method && $sent)>
                        <i class="{{ $m->icon() }}" aria-hidden="true"></i> {{ $m->label() }}
                    </button>
                @endforeach
            </div>
        </form>
    @endif

    @if ($sent ?? true)
        <form method="POST" action="{{ $action }}" class="secure-form" data-submit-once data-otp-form novalidate>
            @csrf
            @if ($recovery)
                <div class="secure-field">
                    <label class="secure-label" for="code">Recovery code</label>
                    <input type="text" id="code" name="code" maxlength="12" placeholder="XXXXX-XXXXX" required autofocus
                        class="secure-input secure-input--code @error('code') is-invalid @enderror"
                        autocomplete="off" autocapitalize="characters" spellcheck="false"
                        @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code') <p class="secure-error" id="code-error" role="alert">{{ $message }}</p> @enderror
                </div>
            @else
                @php $app = isset($method) && $method === \App\Enums\SignInMethod::App; @endphp
                @include('auth.partials.otp-input', [
                    'error' => $errors->first('code'), 'autofocus' => true,
                    'length' => $app ? \App\Services\Auth\Authenticator::DIGITS : config('otp.length'), 'numeric' => $app,
                ])
            @endif

            @isset($rememberDays)
                <label class="secure-check">
                    <input type="checkbox" name="remember_device" value="1" @checked(old('remember_device'))>
                    <span>
                        <strong>Remember this device for {{ $rememberDays }} days</strong>
                        <small>Skip the code on this browser. Your password is still required. Don't tick this on a shared computer.</small>
                    </span>
                </label>
            @endisset

            <button type="submit" class="secure-btn">
                <span>Verify and continue</span><i class="ri-shield-check-line" aria-hidden="true"></i>
            </button>
        </form>
    @endif

    <div class="secure-otp-actions">
        @if ($resendAction)
            <form method="POST" action="{{ $resendAction }}" data-submit-once>
                @csrf
                <button type="submit" class="secure-link-btn" data-countdown="{{ (int) $resendIn }}"
                    @if ($resendIn > 0) disabled @endif>
                    <i class="ri-refresh-line" aria-hidden="true"></i>
                    <span data-countdown-label>{{ $resendIn > 0 ? "Resend code in {$resendIn}s" : 'Resend code' }}</span>
                </button>
            </form>
        @endif

        <form method="POST" action="{{ $cancelAction }}">
            @csrf
            <button type="submit" class="secure-link-btn secure-link-btn--muted">
                <i class="ri-arrow-left-line" aria-hidden="true"></i> Start over
            </button>
        </form>
    </div>

    @if (($hasRecovery ?? false) && ! $recovery)
        <form method="POST" action="{{ route('login.otp.method') }}" class="secure-lost">
            @csrf
            Lost your phone?
            <button type="submit" name="method" value="recovery" class="secure-link-btn">Use a recovery code</button>
        </form>
    @endif

    <p class="secure-note"><i class="ri-lock-line"></i> We will never ask for this code by phone, email or chat.</p>
@endsection
