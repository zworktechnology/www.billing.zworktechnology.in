{{-- Takes $seller and $what (invoice, receipt or statement). --}}
@php
    $phone = $seller['phone'] ? '+91 ' . substr(preg_replace('/\D/', '', $seller['phone']), -10) : null;
    $contact = array_filter([
        'Phone' => [$phone, 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2'],
        'Email' => [$seller['email'], 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2M3.5 7l8.5 6 8.5-6'],
        'Website' => [config('invoice.website'), 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 0 0 0 18M12 3a14 14 0 0 1 0 18'],
    ], fn ($c) => filled($c[0]));
@endphp
<footer class="paper__foot">
    @if ($contact)
        <dl>
            @foreach ($contact as $label => [$value, $icon])
                <div>
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    <dt>{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
    <p>This is a computer generated {{ $what }}{{ $what === 'voucher' ? '' : ', no signature required' }}.</p>
</footer>
