{{-- When a service renews next, and how soon. Takes $domain and $service. --}}
@php
    $due = $domain->nextDue($service);
    $left = $domain->daysLeft($service);
    $soon = $domain->is_active && $left <= \App\Models\Domain::REMIND_DAYS;
@endphp
<span class="cell-title text-nowrap">{{ $due->format('d M Y') }}</span>
@if ($soon)
    <span class="chip text-nowrap {{ $left < 0 ? 'chip--danger' : 'chip--warn' }}">{{ match (true) { $left < 0 => 'Not billed', $left === 0 => 'Today', default => 'In ' . $left . ' ' . Str::plural('day', $left) } }}</span>
@elseif ($domain->is_active)
    <span class="cell-sub text-nowrap">In {{ $left }} days</span>
@endif
