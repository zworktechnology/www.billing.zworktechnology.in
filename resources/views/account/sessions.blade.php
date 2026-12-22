@extends('layouts.app')

@section('title', 'Sessions')
@section('subtitle', 'Devices currently signed in to your account. Sign out any you don\'t recognise.')

@push('styles')
    <link href="{{ asset('assets/css/auth.css') }}?v=14" rel="stylesheet">
@endpush
@push('scripts')
    <script src="{{ asset('assets/js/auth.js') }}?v=6" defer></script>
@endpush

@section('content')
    <section class="panel" aria-labelledby="sessions-heading">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="sessions-heading">Active sessions</h2>
                <p class="panel__desc">
                    {{ $sessions->count() }} {{ \Illuminate\Support\Str::plural('device', $sessions->count()) }} ·
                    sessions end after {{ config('session.lifetime') }} minutes without activity.
                </p>
            </div>
        </div>

        <div class="panel__body">
            @unless ($supported)
                <div class="empty"><i class="ri-information-line"></i>Session tracking needs <code>SESSION_DRIVER=database</code>.</div>
            @else
                <ul class="rows">
                    @foreach ($sessions as $session)
                        <li>
                            <span class="tone {{ $session->current ? 'tone--ok' : 'tone--muted' }}" aria-hidden="true">
                                <i class="{{ $session->device->icon() }}"></i>
                            </span>
                            <div class="rows__main">
                                <div class="rows__title">
                                    {{ $session->device->label() }}
                                    @if ($session->current)
                                        <span class="chip chip--ok"><i class="ri-checkbox-blank-circle-fill" style="font-size:7px"></i> This device</span>
                                    @endif
                                </div>
                                <div class="rows__meta">
                                    {{ $session->ip ?? 'Unknown IP' }} ·
                                    @if ($session->current)
                                        Active now
                                    @else
                                        Last active <time datetime="{{ $session->last_active->toIso8601String() }}"
                                            title="{{ $session->last_active->format('d M Y, h:i A') }}">{{ $session->last_active->diffForHumans() }}</time>
                                    @endif
                                </div>
                            </div>
                            @unless ($session->current)
                                <form method="POST" action="{{ route('account.sessions.destroy', $session->key) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger-soft btn-sm"
                                        data-confirm="Sign out {{ $session->device->label() }}?" data-confirm-note="That device will have to sign in again." data-confirm-yes="Sign out">
                                        <i class="ri-logout-box-r-line"></i><span class="d-none d-sm-inline">Sign out</span>
                                    </button>
                                </form>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            @endunless
        </div>
    </section>

    @if ($supported && $sessions->count() > 1)
        <section class="panel" aria-labelledby="others-heading">
            <div class="panel__head">
                <div>
                    <h2 class="panel__title" id="others-heading">Sign out all other devices</h2>
                    <p class="panel__desc">Ends every session except this one. Confirm with your password.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('account.sessions.others') }}" data-submit-once novalidate>
                @csrf
                @method('DELETE')
                <div class="panel__body">
                    <div style="max-width: 420px">
                        @include('auth.partials.password-input', [
                            'name' => 'current_password', 'id' => 'sessions_password', 'label' => 'Current password',
                            'autocomplete' => 'current-password', 'error' => $errors->sessions->first('current_password'),
                        ])
                    </div>
                </div>
                <div class="panel__foot">
                    <span>You'll stay signed in here.</span>
                    <button type="submit" class="btn btn-danger-soft"><i class="ri-logout-circle-r-line"></i> Sign out other devices</button>
                </div>
            </form>
        </section>
    @endif

    <section class="panel" aria-labelledby="trusted-heading">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="trusted-heading">Remembered devices</h2>
                <p class="panel__desc">
                    Browsers where you ticked "Remember this device" skip the sign-in code for {{ $rememberDays }} days. Your password is always required.
                </p>
            </div>
        </div>
        <div class="panel__body">
            <ul class="sec-list">
                <li>
                    <span class="tone {{ $trustedCount ? 'tone--info' : 'tone--muted' }}" aria-hidden="true"><i class="ri-shield-star-line"></i></span>
                    <div class="sec-list__main">
                        <div class="sec-list__title">
                            {{ $trustedCount }} remembered {{ \Illuminate\Support\Str::plural('browser', $trustedCount) }}
                        </div>
                        <div class="sec-list__meta">
                            {{ $thisTrusted ? 'This browser is remembered.' : 'This browser is not remembered.' }}
                            Changing your password or WhatsApp number clears the others too.
                        </div>
                    </div>
                    @if ($trustedCount)
                        <form method="POST" action="{{ route('account.trusted.forget') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-soft btn-sm" data-confirm="Forget all remembered devices?" data-confirm-note="The sign-in code will be asked again everywhere." data-confirm-yes="Forget all">
                                <i class="ri-delete-bin-line"></i> Forget all
                            </button>
                        </form>
                    @endif
                </li>
            </ul>
        </div>
    </section>
@endsection
