{{-- What a customer brings in and costs. Takes $party, $performance and $period. --}}
@use('App\Support\Money')
@php
    $all = $performance->customers();
    $row = $all->get($party->id) ?? ['invoices' => 0, 'billed' => 0.0, 'collected' => 0.0, 'gst' => 0.0, 'direct' => 0.0, 'spent' => 0.0, 'profit' => 0.0, 'margin' => null, 'due' => 0.0, 'days' => null, 'last' => null];
    $chart = $performance->customerChart($party);
    $spentOn = $performance->spentOn($party);
    $place = fn (string $key) => $row[$key] > 0 ? $all->filter(fn ($r) => $r[$key] > $row[$key])->count() + 1 . ' of ' . $all->count() : '—';
    $total = (float) $all->sum('collected');
@endphp
<section class="panel dash-money" aria-label="Profit">
    <div class="panel__head">
        <div><h2 class="panel__title">Profit from this customer</h2><p class="panel__desc">All branches</p></div>
        @include('parties.period-form')
    </div>
    <dl class="statement">
        <div><dt><i class="dash-key dash-key--billed" aria-hidden="true"></i> Billed</dt><dd class="statement__value money">{{ Money::inr($row['billed']) }}</dd><dd class="statement__hint">{{ $row['invoices'] }} {{ Str::plural('invoice', $row['invoices']) }}</dd></div>
        <div><dt><i class="dash-key dash-key--received" aria-hidden="true"></i> Collected</dt><dd class="statement__value money">{{ Money::inr($row['collected']) }}</dd><dd class="statement__hint">{{ $row['direct'] ? Money::inr($row['direct']) . ' without a receipt' : 'From payment receipts' }}</dd></div>
        <div><dt><i class="dash-key dash-key--spent" aria-hidden="true"></i> Spent on them</dt><dd class="statement__value money">{{ Money::inr($row['spent']) }}</dd><dd class="statement__hint">Ads, domains and other costs</dd></div>
        <div><dt>Profit</dt><dd class="statement__value money {{ $row['profit'] < 0 ? 'is-minus' : '' }}">{{ Money::inr($row['profit']) }}</dd><dd class="statement__hint">{{ $row['gst'] ? 'Collected minus ' . Money::inr($row['gst']) . ' GST and spent' : 'Collected minus spent' }}</dd></div>
    </dl>
</section>

<div class="dash-row">
    <section class="panel dash-row__wide">
        <div class="panel__head">
            <h2 class="panel__title">Money by month</h2>
            <ul class="dash-legend">@foreach ($chart['series'] as $key => $name) <li><i class="dash-key dash-key--{{ $key }}" aria-hidden="true"></i> {{ $name }}</li> @endforeach</ul>
        </div>
        <div class="panel__body">@include('partials.month-chart')</div>
    </section>
    <section class="panel">
        <div class="panel__head"><h2 class="panel__title">Compared with your other customers</h2></div>
        <div class="panel__body">
            <dl class="dash-facts">
                <div><dt>Place by profit</dt><dd>{{ $place('profit') }}</dd></div>
                <div><dt>Place by money paid</dt><dd>{{ $place('collected') }}</dd></div>
                <div><dt>Share of all money collected</dt><dd>{{ $total > 0 ? round($row['collected'] / $total * 100, 1) . '%' : '—' }}</dd></div>
                <div><dt>Profit margin</dt><dd>{{ $row['margin'] !== null ? $row['margin'] . '%' : '—' }}</dd></div>
                <div><dt>Pays after</dt><dd>{{ $row['days'] !== null ? $row['days'] . ' ' . Str::plural('day', $row['days']) : '—' }}</dd></div>
                <div><dt>Last invoice</dt><dd>{{ $row['last']?->format('d M Y') ?? '—' }}</dd></div>
                <div><dt>Still owes today</dt><dd>{{ Money::inr($row['due']) }}</dd></div>
            </dl>
            @if ($spentOn->isNotEmpty())
                <h3 class="dash-sub">Spent on them, by who was paid</h3>
                @include('partials.bars', ['bars' => $spentOn->take(5)->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(), 'color' => 'spent'])
            @endif
        </div>
    </section>
</div>
