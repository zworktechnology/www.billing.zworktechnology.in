@extends('layouts.app')

@section('title', 'Profile')
@section('subtitle', 'Your personal details and the contacts we use to verify it\'s you.')

@push('styles')
    <link href="{{ asset('assets/css/auth.css') }}?v=14" rel="stylesheet">
@endpush
@push('scripts')
    <script src="{{ asset('assets/js/auth.js') }}?v=6" defer></script>
@endpush

@php
    $contacts = [
        'email' => [
            'label' => 'Email address',
            'icon' => 'ri-mail-line',
            'tone' => 'info',
            'value' => $user->email,
            'hint' => 'Used for account notices and email codes.',
            'input' => ['type' => 'email', 'inputmode' => 'email', 'autocomplete' => 'email', 'placeholder' => 'name@company.com', 'maxlength' => 255],
            'new' => 'New email address',
        ],
        'mobile' => [
            'label' => 'WhatsApp number',
            'icon' => 'ri-whatsapp-line',
            'tone' => 'ok',
            'value' => \App\Support\Phone::mask($user->mobile),
            'hint' => 'Receives your sign-in and password-reset codes.',
            'input' => ['type' => 'tel', 'inputmode' => 'numeric', 'autocomplete' => 'tel-national', 'placeholder' => '10-digit mobile number', 'maxlength' => 10],
            'new' => 'New WhatsApp number',
        ],
    ];
@endphp

@section('content')
    <section class="panel profile-card" aria-label="Account summary">
        @include('partials.avatar', ['user' => $user, 'class' => 'app-avatar app-avatar--xl'])
        <div class="profile-card__main">
            <h2 class="profile-card__name">{{ $user->name }}</h2>
            <p class="profile-card__handle">{{ '@' . $user->username }}</p>
            <div class="profile-card__chips">
                <span class="chip chip--ok"><i class="ri-shield-check-line"></i> Two-factor on</span>
                @if ($user->email_verified_at)
                    <span class="chip chip--primary"><i class="ri-mail-check-line"></i> Email verified</span>
                @endif
            </div>
            <div class="avatar-actions">
                <form method="POST" action="{{ route('account.avatar.update') }}" enctype="multipart/form-data" data-avatar-form>
                    @csrf
                    <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp" class="visually-hidden" required
                        aria-describedby="avatar-error">
                    <label for="avatar" class="btn btn-outline btn-sm"><i class="ri-camera-line" aria-hidden="true"></i> <span data-avatar-label>{{ $user->avatar ? 'Change picture' : 'Add picture' }}</span></label>
                    <button type="submit" class="btn btn-primary btn-sm avatar-actions__nojs">Upload</button>
                </form>
                @if ($user->avatar)
                    <form method="POST" action="{{ route('account.avatar.destroy') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline btn-sm" data-confirm="Remove your profile picture?" data-confirm-note="Your initials will be shown instead." data-confirm-yes="Remove">Remove</button>
                    </form>
                @endif
            </div>
            <p class="avatar-error" id="avatar-error" role="alert" data-avatar-error>{{ $errors->avatar->first('avatar') }}</p>
        </div>
        <dl class="profile-card__facts">
            <div><dt>Member since</dt><dd>{{ $user->created_at?->format('d M Y') ?? '—' }}</dd></div>
            <div><dt>Last sign-in</dt><dd>{{ $user->last_login_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        </dl>
    </section>

    <div class="row g-4">
        <div class="col-xl-6">
            <section class="panel" aria-labelledby="details-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="details-heading">Personal details</h2>
                        <p class="panel__desc">Your username is also what you sign in with.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('account.profile.update') }}" data-submit-once novalidate>
                    @csrf
                    @method('PUT')
                    <div class="panel__body">
                        <div class="mb-3">
                            <label for="name" class="form-label">Full name</label>
                            <input type="text" id="name" name="name" maxlength="100" autocomplete="name" required
                                class="form-control @error('name', 'details') is-invalid @enderror"
                                value="{{ old('name', $user->name) }}">
                            @error('name', 'details') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label for="username" class="form-label">Username</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text">@</span>
                                <input type="text" id="username" name="username" maxlength="30" autocomplete="username"
                                    autocapitalize="none" spellcheck="false" required
                                    class="form-control @error('username', 'details') is-invalid @enderror"
                                    value="{{ old('username', $user->username) }}">
                                @error('username', 'details') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-text">Letters, numbers, dots, dashes and underscores.</div>
                        </div>
                    </div>
                    <div class="panel__foot">
                        <span>Changes are recorded in your activity log.</span>
                        <button type="submit" class="btn btn-primary"><i class="ri-save-3-line"></i> Save changes</button>
                    </div>
                </form>
            </section>
        </div>

        <div class="col-xl-6">
            <section class="panel" aria-labelledby="contact-heading">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title" id="contact-heading">Contact details</h2>
                        <p class="panel__desc">To change one, we send a code to your current <em>and</em> your new contact.</p>
                    </div>
                </div>

                <div class="panel__body">
                    @if ($change)
                        {{-- A change is in progress: both codes are needed --}}
                        <p class="mb-3">
                            Changing your <strong>{{ $change->noun }}</strong>. Enter both codes we sent by {{ $change->via }}.
                        </p>

                        <form method="POST" action="{{ route('account.contact.verify') }}" data-submit-once novalidate>
                            @csrf
                            @foreach (['current' => 'Current', 'new' => 'New'] as $side => $title)
                                @php $done = $change->{$side . '_ok'}; @endphp
                                <div class="verify-step {{ $done ? 'is-done' : '' }}">
                                    <div class="verify-step__head">
                                        <span class="verify-step__title">{{ $title }} {{ $change->noun }}</span>
                                        @if ($done)
                                            <span class="chip chip--ok"><i class="ri-check-line"></i> Verified</span>
                                        @endif
                                    </div>
                                    <span class="verify-step__to">Code sent to {{ $change->{$side} }}</span>
                                    @unless ($done)
                                        @include('auth.partials.otp-input', [
                                            'id' => "code_{$side}", 'name' => "code_{$side}",
                                            'error' => $errors->contactOtp->first("code_{$side}"),
                                            'autofocus' => $side === 'current' || $change->current_ok,
                                        ])
                                    @endunless
                                </div>
                            @endforeach

                            <button type="submit" class="btn btn-primary w-100 mt-3">
                                <i class="ri-shield-check-line"></i> Verify and update
                            </button>
                        </form>

                        <div class="secure-otp-actions">
                            <form method="POST" action="{{ route('account.contact.resend') }}" data-submit-once>
                                @csrf
                                <button type="submit" class="secure-link-btn" data-countdown="{{ (int) $change->resend_in }}" @if ($change->resend_in > 0) disabled @endif>
                                    <i class="ri-refresh-line"></i>
                                    <span data-countdown-label>{{ $change->resend_in > 0 ? "Resend code in {$change->resend_in}s" : 'Resend code' }}</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('account.contact.cancel') }}">
                                @csrf
                                <button type="submit" class="secure-link-btn secure-link-btn--muted">Cancel change</button>
                            </form>
                        </div>
                    @else
                        @foreach ($contacts as $type => $c)
                            @php $open = $errors->getBag($type)->any(); @endphp
                            <div class="contact">
                                <div class="contact__row">
                                    <span class="tone tone--{{ $c['tone'] }}" aria-hidden="true"><i class="{{ $c['icon'] }}"></i></span>
                                    <div class="contact__main">
                                        <div class="contact__label">{{ $c['label'] }}</div>
                                        <div class="contact__value">{{ $c['value'] }}</div>
                                    </div>
                                    <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="collapse"
                                        data-bs-target="#change-{{ $type }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="change-{{ $type }}">
                                        <i class="ri-edit-line"></i> Change
                                    </button>
                                </div>

                                <div class="collapse {{ $open ? 'show' : '' }}" id="change-{{ $type }}">
                                    <form method="POST" action="{{ route('account.contact.request', $type) }}" class="contact__form" data-submit-once novalidate>
                                        @csrf
                                        <label for="new-{{ $type }}" class="form-label">{{ $c['new'] }}</label>
                                        <input id="new-{{ $type }}" name="value" required
                                            type="{{ $c['input']['type'] }}" inputmode="{{ $c['input']['inputmode'] }}"
                                            autocomplete="{{ $c['input']['autocomplete'] }}" placeholder="{{ $c['input']['placeholder'] }}"
                                            maxlength="{{ $c['input']['maxlength'] }}" autocapitalize="none" spellcheck="false"
                                            value="{{ $open ? old('value') : '' }}"
                                            class="form-control @if ($errors->getBag($type)->has('value')) is-invalid @endif">
                                        @if ($errors->getBag($type)->has('value'))
                                            <div class="invalid-feedback">{{ $errors->getBag($type)->first('value') }}</div>
                                        @else
                                            <div class="form-text">{{ $c['hint'] }}</div>
                                        @endif
                                        <div class="contact__actions">
                                            <button type="submit" class="btn btn-primary btn-sm"><i class="ri-send-plane-line"></i> Get codes</button>
                                            <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="collapse" data-bs-target="#change-{{ $type }}">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                @unless ($change)
                    <div class="panel__foot">
                        <span><i class="ri-lock-line"></i> Codes expire in {{ config('otp.ttl') }} minutes and work once.</span>
                    </div>
                @endunless
            </section>
        </div>
    </div>
@endsection
