@php
    // Empty details are left out.
    $cards = [
        'Business and tax' => [
            'Business name' => $party->company_name,
            'GST type' => \App\Models\Party::GST_TREATMENTS[$party->gst_treatment],
            'GSTIN' => $party->gstin,
            'PAN' => $party->pan,
            'Udyam (MSME) number' => $party->udyam_number,
            'Opening date' => $party->opening_date?->format('d M Y'),
        ],
        'Billing address' => [
            'Street address' => $party->address,
            'City' => $party->city,
            'State' => $party->state,
            $party->isOverseas() ? 'Postal code' : 'PIN code' => $party->pincode,
            'Country' => $party->country,
        ],
        'Payment' => [
            'Payment terms' => $terms,
            'Credit limit' => $isVendor ? null : ($party->credit_limit !== null ? \App\Support\Money::inr($party->credit_limit) : 'No limit'),
            'Old balance' => $party->old_balance !== null ? \App\Support\Money::inr($party->old_balance) . ' on ' . $party->old_balance_date->format('d M Y') . ($money['old'] > 0 ? ', ' . \App\Support\Money::inr($money['old']) . ' still to pay' : ', paid') : null,
            'TDS rate' => $party->tds_percent !== null ? (float) $party->tds_percent . '%' : null,
            'Account holder' => $party->bank_holder,
            'Bank' => $party->bank_name,
            'Account number' => $party->maskedAccount(),
            $party->isOverseas() ? 'SWIFT code' : 'IFSC code' => $party->bank_code,
            'UPI ID' => $party->upi_id,
        ],
    ];
    $dial = fn (?string $n) => $n && ! str_starts_with($n, '+') ? '+91' . $n : $n;
    $whatsapp = $party->whatsappNumber();
    $person = array_filter([$party->designation,
        $party->birth_date ? 'Born ' . $party->birth_date->format('d M Y') : null,
        $party->wedding_date ? 'Wedding ' . $party->wedding_date->format('d M Y') : null]);
@endphp

<div class="party-grid">
    <div class="party-grid__col">
        @foreach ($cards as $title => $facts)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">{{ $title }}</h2></div>
                <dl class="facts">
                    @foreach (array_filter($facts, fn ($v) => filled($v)) as $label => $value)
                        <div @class(['is-wide' => $label === 'Street address'])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>

    <div class="party-grid__col">
        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Contact</h2></div>
            <ul class="party-list">
                @if ($party->name)
                    <li><span class="is-main">{{ $party->name }} @if ($person) <small>{{ implode(' · ', $person) }}</small> @endif</span></li>
                @endif
                @if ($party->mobile)
                    <li>
                        <span class="is-main">{{ $party->mobile }} <small>Mobile</small></span>
                        <span class="party-list__links"><a href="tel:{{ $dial($party->mobile) }}" class="icon-btn-sm" title="Call" aria-label="Call {{ $party->mobile }}"><i class="ri-phone-line"></i></a></span>
                    </li>
                @endif
                @if ($whatsapp)
                    <li>
                        <span class="is-main">{{ $whatsapp }} <small>WhatsApp</small></span>
                        <span class="party-list__links"><a href="https://wa.me/{{ ltrim($dial($whatsapp), '+') }}" target="_blank" rel="noopener noreferrer" class="icon-btn-sm" title="Open WhatsApp" aria-label="WhatsApp {{ $whatsapp }}"><i class="ri-whatsapp-line"></i></a></span>
                    </li>
                @endif
                @if ($party->email)
                    <li>
                        <span class="is-main">{{ $party->email }} <small>Email</small></span>
                        <span class="party-list__links"><a href="mailto:{{ $party->email }}" class="icon-btn-sm" title="Email" aria-label="Email {{ $party->email }}"><i class="ri-mail-line"></i></a></span>
                    </li>
                @endif
                @if ($party->website)
                    <li>
                        <span class="is-main">{{ preg_replace('#^https?://#i', '', $party->website) }} <small>Website</small></span>
                        <span class="party-list__links"><a href="{{ $party->website }}" target="_blank" rel="noopener noreferrer" class="icon-btn-sm" title="Open website" aria-label="Open website"><i class="ri-external-link-line"></i></a></span>
                    </li>
                @endif
            </ul>
        </section>

        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Branches</h2></div>
            <ul class="party-list">
                @foreach ($party->branches as $branch)
                    <li><span class="is-main">{{ $branch->name }}</span><span class="code-tag">{{ $branch->code }}</span></li>
                @endforeach
            </ul>
        </section>

        @if ($party->notes)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Notes</h2></div>
                <p class="party-notes">{{ $party->notes }}</p>
            </section>
        @endif
    </div>
</div>
