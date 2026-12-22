{{-- One labelled text input. Takes $name, $label, $party and optionally $size (f-1, f-2, f-3 per row), $required, $help, $type, $attrs, $upper, $value, $when, $prefix, $prefixWhen, $suffix. --}}
@php $bad = $errors->has($name); @endphp
<div class="{{ $size ?? 'f-2' }}" @isset($when) data-when="{{ $when }}" @endisset>
    <label for="{{ $name }}" class="form-label"><span data-label-for="{{ $name }}">{{ $label }}</span><span class="text-danger {{ ($required ?? false) ? '' : 'd-none' }}" data-star-for="{{ $name }}"> *</span></label>
    <div class="input-group">
        @isset($prefix) <span class="input-group-text" @isset($prefixWhen) data-when="{{ $prefixWhen }}" @endisset>{{ $prefix }}</span> @endisset
        <input type="{{ $type ?? 'text' }}" id="{{ $name }}" name="{{ $name }}" autocomplete="off" {!! $attrs ?? '' !!}
            @if ($bad || ($help ?? false)) aria-describedby="{{ $name }}-help" @endif
            class="form-control {{ ($upper ?? false) ? 'text-uppercase' : '' }} {{ $bad ? 'is-invalid' : '' }}" value="{{ old($name, $value ?? $party->{$name}) }}">
        @isset($suffix) <span class="input-group-text">{{ $suffix }}</span> @endisset
    </div>
    @if ($bad)
        <div class="invalid-feedback d-block" id="{{ $name }}-help">{{ $errors->first($name) }}</div>
    @elseif ($help ?? false)
        <div class="form-text" id="{{ $name }}-help">{{ $help }}</div>
    @endif
</div>
