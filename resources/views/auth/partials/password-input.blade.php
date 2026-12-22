{{--
    Password field with show/hide toggle.
    @param name, id, label, autocomplete, error (bag-aware message), meter (bool), match (id of field to match)
--}}
@php
    $meter = $meter ?? false;
    $match = $match ?? null;
@endphp

<div class="secure-field">
    <label class="secure-label" for="{{ $id }}">{{ $label }}</label>
    <div class="secure-input-wrap">
        <i class="ri-lock-2-line secure-input-icon" aria-hidden="true"></i>
        <input type="password" id="{{ $id }}" name="{{ $name }}"
            class="secure-input @if ($error) is-invalid @endif"
            autocomplete="{{ $autocomplete }}" maxlength="128" required
            @if (!empty($placeholder)) placeholder="{{ $placeholder }}" @endif
            @if ($meter) data-strength="{{ $id }}-strength" aria-describedby="{{ $id }}-strength" @endif
            @if ($match) data-match="{{ $match }}" aria-describedby="{{ $id }}-match" @endif
            @if ($error) aria-invalid="true" @endif
            @if (!empty($autofocus)) autofocus @endif>
        <button type="button" class="secure-reveal" data-reveal="{{ $id }}" aria-label="Show password" aria-pressed="false">
            <i class="ri-eye-line" aria-hidden="true"></i>
        </button>
    </div>

    @if ($error)
        <p class="secure-error" role="alert">{{ $error }}</p>
    @endif

    @if ($meter)
        <div class="secure-strength" id="{{ $id }}-strength" aria-live="polite">
            <div class="secure-strength__bar"><span data-bar></span></div>
            <ul class="secure-rules">
                <li data-rule="length">At least 10 characters</li>
                <li data-rule="upper">An uppercase letter</li>
                <li data-rule="lower">A lowercase letter</li>
                <li data-rule="number">A number</li>
                <li data-rule="symbol">A symbol (! @ # …)</li>
            </ul>
        </div>
    @endif

    @if ($match)
        <p class="secure-match" id="{{ $id }}-match" aria-live="polite" hidden></p>
    @endif
</div>
