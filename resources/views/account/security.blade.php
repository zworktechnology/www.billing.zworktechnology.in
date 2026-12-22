@extends('layouts.app')

@section('title', 'Password & security')
@section('subtitle', 'Keep your password strong and see how your account is protected.')

@push('styles')
    <link href="{{ asset('assets/css/auth.css') }}?v=14" rel="stylesheet">
@endpush
@push('scripts')
    <script src="{{ asset('assets/js/auth.js') }}?v=6" defer></script>
@endpush

@php
    $pwAge = $user->password_changed_at;
    $pwOld = ! $pwAge || $pwAge->lt(now()->subDays(90));
@endphp

@section('content')
    @include('account.partials.two-factor')

    <div class="row g-4">
        <div class="col-xl-7">
            <section class="panel" aria-labelledby="pw-heading">
                <div class="panel__head">
                    <div class="d-flex gap-3 align-items-start">
                        <span class="tone tone--primary" aria-hidden="true"><i class="ri-lock-password-line"></i></span>
                        <div>
                            <h2 class="panel__title" id="pw-heading">Change password</h2>
                            <p class="panel__desc">Saving a new password signs you out on every other device.</p>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('account.password.update') }}" data-submit-once novalidate>
                    @csrf
                    @method('PUT')
                    <div class="panel__body">
                        <div class="secure-form">
                            @include('auth.partials.password-input', [
                                'name' => 'current_password', 'id' => 'current_password', 'label' => 'Current password',
                                'autocomplete' => 'current-password', 'error' => $errors->password->first('current_password'),
                            ])
                            @include('auth.partials.password-input', [
                                'name' => 'password', 'id' => 'new_password', 'label' => 'New password',
                                'autocomplete' => 'new-password', 'error' => $errors->password->first('password'), 'meter' => true,
                            ])
                            @include('auth.partials.password-input', [
                                'name' => 'password_confirmation', 'id' => 'new_password_confirmation', 'label' => 'Confirm new password',
                                'autocomplete' => 'new-password', 'error' => null, 'match' => 'new_password',
                            ])
                        </div>
                    </div>
                    <div class="panel__foot">
                        <span><i class="ri-time-line"></i> {{ $pwAge ? 'Last changed ' . $pwAge->diffForHumans() : 'Never changed' }}</span>
                        <button type="submit" class="btn btn-primary"><i class="ri-key-2-line"></i> Update password</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="col-xl-5">
            <section class="panel" aria-labelledby="protect-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="protect-heading">How your account is protected</h2>
                        <p class="panel__desc">An overview of your sign-in security.</p>
                    </div>
                </div>
                <div class="panel__body">
                    <ul class="sec-list">
                        <li>
                            <span class="tone tone--{{ $pwOld ? 'warn' : 'ok' }}" aria-hidden="true"><i class="ri-key-2-line"></i></span>
                            <div class="sec-list__main">
                                <div class="sec-list__title">Password</div>
                                <div class="sec-list__meta">{{ $pwAge ? 'Changed ' . $pwAge->diffForHumans() : 'Never changed' }}</div>
                            </div>
                            @if ($pwOld)
                                <span class="chip chip--warn">Update soon</span>
                            @else
                                <span class="chip chip--ok">Good</span>
                            @endif
                        </li>
                        <li>
                            <span class="tone tone--info" aria-hidden="true"><i class="ri-device-line"></i></span>
                            <div class="sec-list__main">
                                <div class="sec-list__title">Signed-in devices</div>
                                <div class="sec-list__meta">
                                    {{ $sessionCount === null ? 'Not tracked' : $sessionCount . ' active ' . \Illuminate\Support\Str::plural('session', $sessionCount) }}
                                </div>
                            </div>
                            <a href="{{ route('account.sessions') }}" class="btn btn-outline btn-sm">Manage</a>
                        </li>
                        <li>
                            <span class="tone tone--primary" aria-hidden="true"><i class="ri-contacts-book-line"></i></span>
                            <div class="sec-list__main">
                                <div class="sec-list__title">Email &amp; WhatsApp number</div>
                                <div class="sec-list__meta">Changing them needs codes to old and new</div>
                            </div>
                            <a href="{{ route('account.profile') }}" class="btn btn-outline btn-sm">Edit</a>
                        </li>
                    </ul>
                </div>
            </section>

            <section class="panel" aria-labelledby="events-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="events-heading">Recent security events</h2>
                        <p class="panel__desc">Password, contact and device changes.</p>
                    </div>
                    <a href="{{ route('account.activity') }}" class="btn btn-outline btn-sm">View all</a>
                </div>
                <div class="panel__body">
                    @if ($events->isEmpty())
                        <div class="empty"><i class="ri-shield-check-line"></i>Nothing to report yet.</div>
                    @else
                        <ul class="rows">
                            @foreach ($events as $entry)
                                @include('account.partials.activity-row', ['entry' => $entry])
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection
