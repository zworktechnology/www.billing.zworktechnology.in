{{-- Takes $seller, $heading and, for another line below it, $under. --}}
<header class="paper__head">
    <div>
        <img src="{{ asset('assets/images/invoice-logo-dark.png') }}" alt="{{ $seller['name'] }}">
        <span>{{ config('invoice.tagline') }}</span>
    </div>
    <div>
        <h2>{{ $heading }}</h2>
        <span>{{ $under ?? 'Original for recipient' }}</span>
    </div>
</header>
