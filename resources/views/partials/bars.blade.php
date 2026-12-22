{{-- One bar per line, longest = highest value. Takes $bars (label, value, maybe url) and $color. --}}
@php $highest = max(1, collect($bars)->max('value')); @endphp
<ul class="dash-bars">
    @foreach ($bars as $bar)
        <li>
            @if (isset($bar['url'])) <a href="{{ $bar['url'] }}">{{ $bar['label'] }}</a> @else <span>{{ $bar['label'] }}</span> @endif
            <strong>{{ \App\Support\Money::inr($bar['value']) }}</strong>
            <span class="dash-bars__track" aria-hidden="true">@if ($bar['value'] > 0) <i class="dash-key--{{ $color }}" style="width:{{ round($bar['value'] / $highest * 100, 2) }}%"></i> @endif</span>
        </li>
    @endforeach
</ul>
