@php
    [$tone, $text] = match ($year->status()) {
        'current' => ['ok', 'Current'],
        'upcoming' => ['info', 'Upcoming'],
        'ended' => ['warn', 'Ended, not closed'],
        'closed' => ['muted', 'Closed'],
    };
@endphp
<span class="chip chip--{{ $tone }}">{{ $text }}</span>
