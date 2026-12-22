{{-- Settings → Password & security → Two-factor authentication --}}
@php
    use App\Enums\SignInMethod;

    $isOn = fn ($m) => in_array($m, $methodsOn, true);
    $tag = fn ($m) => $isOn($m) ? ($m === $mainMethod ? 'main' : 'backup') : null;
    $codesLeft = count($recoveryCodes);
@endphp

<section class="panel mb-4" id="two-factor" aria-labelledby="tf-heading">
    <div class="panel__head">
        <div>
            <h2 class="panel__title" id="tf-heading">Two-factor authentication</h2>
            <p class="panel__desc">Required for everyone. After your password, you enter a code from one of these.</p>
        </div>
        <span class="chip chip--ok">On</span>
    </div>

    <div class="panel__body">
        <ul class="tf-list">
            <li>
                <div class="tf-row">
                    <div class="tf-row__main">
                        <div class="tf-row__title">Authenticator app @include('account.partials.two-factor-tag', ['tag' => $tag(SignInMethod::App)])</div>
                        <div class="tf-row__meta">
                            Authy, Google Authenticator, Microsoft Authenticator or similar.
                            {{ $user->hasAuthenticator() ? 'Added ' . $user->authenticator_enabled_at->format('d M Y') . '.' : 'Works without internet or signal.' }}
                        </div>
                    </div>
                    <div class="tf-row__actions">
                        @if ($user->hasAuthenticator() && $mainMethod !== SignInMethod::App)
                            @include('account.partials.two-factor-main', ['method' => SignInMethod::App])
                        @endif
                        <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#confirm-password"
                            data-action="{{ route('account.two-factor.app.start') }}" data-verb="POST"
                            data-title="Set up authenticator app" data-text="Enter your password to see the QR code." data-button="Continue">{{ $user->hasAuthenticator() ? 'Set up again' : 'Set up' }}</button>
                        @if ($user->hasAuthenticator())
                            <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#confirm-password"
                                data-action="{{ route('account.two-factor.app.remove') }}" data-verb="DELETE"
                                data-title="Remove authenticator app" data-text="Codes from your app will stop working for sign-in." data-button="Remove">Remove</button>
                        @endif
                    </div>
                </div>

                @if ($setup)
                    <div class="tf-setup">
                        <div class="tf-setup__qr" role="img" aria-label="QR code for your authenticator app">{!! $setup->qr !!}</div>
                        <div class="tf-setup__steps">
                            <ol>
                                <li>Open your authenticator app and choose to add an account.</li>
                                <li>Scan this QR code. On this phone already? <a href="{{ $setup->uri }}">Open it in your app</a>.</li>
                                <li>Enter the 6-digit code the app shows.</li>
                            </ol>
                            <p class="tf-setup__key">Can't scan it? Type this key into the app: <code>{{ $setup->key }}</code></p>

                            <form method="POST" action="{{ route('account.two-factor.app.confirm') }}" class="tf-setup__form" data-submit-once novalidate>
                                @csrf
                                @include('auth.partials.otp-input', [
                                    'id' => 'app_code', 'error' => $errors->authenticator->first('code'),
                                    'length' => \App\Services\Auth\Authenticator::DIGITS, 'numeric' => true, 'autofocus' => true,
                                ])
                                <button type="submit" class="btn btn-primary mt-3">Turn on</button>
                                <button type="submit" class="btn btn-outline mt-3" form="cancel-app-setup">Cancel</button>
                            </form>
                            <form method="POST" action="{{ route('account.two-factor.app.cancel') }}" id="cancel-app-setup">@csrf</form>
                        </div>
                    </div>
                @endif
            </li>

            @foreach ([
                [SignInMethod::WhatsApp, 'WhatsApp code', $user->mobile ? $maskedMobile : null, 'Add number', 'No WhatsApp number added. Add one on your profile to get codes on WhatsApp.'],
                [SignInMethod::Email, 'Email code', $user->email, 'Add email', 'No email address added. Add one on your profile to get codes by email.'],
            ] as [$m, $name, $contact, $add, $none])
                <li>
                    <div class="tf-row">
                        <div class="tf-row__main">
                            <div class="tf-row__title">{{ $name }} @include('account.partials.two-factor-tag', ['tag' => $tag($m)])</div>
                            <div class="tf-row__meta">{{ $contact ? ($isOn($m) ? 'On' : 'Off') . ' · ' . $contact : $none }}</div>
                        </div>
                        <div class="tf-row__actions">
                            @if (! $contact)
                                <a href="{{ route('account.profile') }}" class="btn btn-outline btn-sm">{{ $add }}</a>
                            @else
                                @if ($isOn($m) && $m !== $mainMethod)
                                    @include('account.partials.two-factor-main', ['method' => $m])
                                @endif
                                @if (! $isOn($m) || count($methodsOn) > 1)
                                    <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#confirm-password"
                                        data-action="{{ route('account.two-factor.toggle', $m->value) }}" data-verb="PATCH" data-on="{{ $isOn($m) ? 0 : 1 }}"
                                        data-title="Turn {{ $isOn($m) ? 'off' : 'on' }} {{ $m->label() }} codes"
                                        data-text="{{ $isOn($m) ? 'You will no longer be able to sign in with a code sent to' : 'Sign-in codes can be sent to' }} {{ $contact }}."
                                        data-button="Turn {{ $isOn($m) ? 'off' : 'on' }}">Turn {{ $isOn($m) ? 'off' : 'on' }}</button>
                                @endif
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="tf-recovery">
            <div class="tf-row">
                <div class="tf-row__main">
                    <div class="tf-row__title">Recovery codes</div>
                    <div class="tf-row__meta">
                        {{ $codesLeft ? $codesLeft . ' of ' . \App\Services\Auth\RecoveryCodes::COUNT . ' left. Use one if you lose your phone.' : 'None yet. Make some so you can sign in if you lose your phone.' }}
                    </div>
                </div>
                <div class="tf-row__actions">
                    @if ($codesLeft)
                        <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#confirm-password"
                            data-action="{{ route('account.two-factor.recovery.view') }}" data-verb="POST"
                            data-title="View recovery codes" data-text="Make sure nobody can see your screen." data-button="View codes">View codes</button>
                    @endif
                    <button type="button" class="btn btn-outline btn-sm" data-bs-toggle="modal" data-bs-target="#confirm-password"
                        data-action="{{ route('account.two-factor.recovery.new') }}" data-verb="POST"
                        data-title="Make new recovery codes" data-text="{{ $codesLeft ? 'Your current codes will stop working.' : 'You will get 10 codes. Each one works once.' }}" data-button="Make codes">{{ $codesLeft ? 'Make new codes' : 'Make codes' }}</button>
                </div>
            </div>

            @if ($showRecovery && $codesLeft)
                <div class="tf-codes">
                    <ul data-recovery-codes>
                        @foreach ($recoveryCodes as $code)
                            <li>{{ $code }}</li>
                        @endforeach
                    </ul>
                    <p>Keep these somewhere safe, not on the phone you sign in with. They disappear when you leave this page.</p>
                    <button type="button" class="btn btn-primary btn-sm" data-copy-codes>Copy codes</button>
                </div>
            @endif
        </div>
    </div>
</section>

{{-- One password box, filled in by whichever button opened it. --}}
<div class="modal fade" id="confirm-password" tabindex="-1" aria-labelledby="confirm-password-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" data-confirm-form>
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="on" value="1">
            <div class="modal-body">
                <h2 class="panel__title" id="confirm-password-title">Confirm your password</h2>
                <p class="panel__desc mb-3" data-confirm-text></p>
                @include('auth.partials.password-input', [
                    'name' => 'current_password', 'id' => 'tf_password', 'label' => 'Current password',
                    'autocomplete' => 'current-password', 'error' => null,
                ])
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-confirm-button>Continue</button>
            </div>
        </form>
    </div>
</div>
