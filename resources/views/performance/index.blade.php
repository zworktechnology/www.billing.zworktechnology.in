@extends('layouts.app')

@use('App\Http\Controllers\Reports\PerformanceController')
@use('App\Support\Money')

@section('title', 'Performance')
@section('subtitle', $period->label() . ', ' . ($branch ? $branch->name : 'all branches') . '.')

@include('billing.paper-assets')

@php
    $keep = ($period->key === 'fy' ? [] : $period->query()) + array_filter(['branch' => $branch?->uid]);
    $link = fn (array $change = []) => route('performance.index', array_filter($change + $keep + ['tab' => $tab === 'vendors' ? 'vendors' : null, 'sort' => $sort === 'profit' ? null : $sort]));
    $isVendors = $tab === 'vendors';
    $rows = $isVendors ? $vendors : $customers;
    $open = fn ($party) => auth()->user()->can($party->type . 's.view') && ! $party->trashed() ? route($party->type . 's.show', [$party] + ($period->query())) : null;
    $orDash = fn (float $n) => $n ? Money::inr($n) : '—';
    $days = fn (?int $n) => $n === null ? '—' : $n . ' ' . Str::plural('day', $n);
    $margin = fn (?float $n) => $n === null ? '—' : $n . '%';

    $top = fn (string $key) => $all->where($key, '>', 0)->sortByDesc($key);
    $bars = fn (string $key) => $top($key)->take(5)->map(fn ($r) => ['label' => $r['party']->displayName(), 'value' => $r[$key], 'url' => $open($r['party'])])->values();
    $paying = $all->whereNotNull('days');
    $best = array_filter([
        'Top payer' => ['ri-trophy-line', $top('collected')->first(), fn ($r) => Money::inr($r['collected']) . ' paid'],
        'Most profitable' => ['ri-medal-line', $top('profit')->first(), fn ($r) => Money::inr($r['profit']) . ' profit'],
        'Billed the most' => ['ri-bill-line', $top('billed')->first(), fn ($r) => Money::inr($r['billed']) . ', ' . $r['invoices'] . ' ' . Str::plural('invoice', $r['invoices'])],
        'You spent the most on' => ['ri-shopping-bag-3-line', $top('spent')->first(), fn ($r) => Money::inr($r['spent']) . ' spent'],
        'Pays the fastest' => ['ri-speed-line', $paying->count() > 1 ? $paying->sortBy('days')->first() : null, fn ($r) => 'After ' . $days($r['days'])],
        'Pays the slowest' => ['ri-timer-line', $paying->count() > 1 ? $paying->sortByDesc('days')->first() : null, fn ($r) => 'After ' . $days($r['days'])],
    ], fn ($b) => $b[1]);
    $loss = $all->where('profit', '<', 0)->sortBy('profit');
    $quiet = $all->filter(fn ($r) => $r['last'] && $r['party']->is_active && ! $r['party']->trashed() && $r['last']->lt(today()->subDays(45)))->sortBy('last');
    $fileName = 'Performance ' . ($isVendors ? 'vendors ' : '') . $period->fileLabel();
@endphp

@if ($seller && $rows->isNotEmpty())
    @section('actions')
        <div class="d-flex flex-wrap gap-2">@include('reports.actions')</div>
    @endsection
@endif

@section('content')
    <section class="panel perf-filters">
        <form method="GET" action="{{ route('performance.index') }}" class="filters" data-filters>
            @if ($isVendors) <input type="hidden" name="tab" value="vendors"> @endif
            <div class="toolbar__filters filters__row filters__row--wide">
                @if ($branches->count() > 1)
                    <select name="branch" class="form-select" data-auto-submit aria-label="Branch">
                        <option value="">All branches</option>
                        @foreach ($branches as $b) <option value="{{ $b->uid }}" @selected($branch?->is($b))>{{ $b->name }}</option> @endforeach
                    </select>
                @endif
                @include('partials.period')
                <nav class="seg" aria-label="Who to show">
                    <a href="{{ $link(['tab' => null, 'sort' => null]) }}" class="{{ $isVendors ? '' : 'is-active' }}">Customers {{ $customers->count() }}</a>
                    <a href="{{ $link(['tab' => 'vendors', 'sort' => null]) }}" class="{{ $isVendors ? 'is-active' : '' }}">Vendors {{ $vendors->count() }}</a>
                </nav>
            </div>
        </form>
    </section>

    @unless ($isVendors)
        <dl class="panel statement statement--3 perf-totals">
            <div><dt>Collected</dt><dd class="statement__value money">{{ Money::inr($totals['collected']) }}</dd><dd class="statement__hint">{{ Money::inr($totals['gst']) }} of it is GST</dd></div>
            <div><dt>Spent on customers</dt><dd class="statement__value money">{{ Money::inr($totals['spent']) }}</dd><dd class="statement__hint">Ads, domains and other client payments</dd></div>
            <div><dt>Profit from customers</dt><dd class="statement__value money {{ $totals['profit'] < 0 ? 'is-minus' : '' }}">{{ Money::inr($totals['profit']) }}</dd><dd class="statement__hint">Collected minus GST and spent on them</dd></div>
            <div><dt>Billed</dt><dd class="statement__value money">{{ Money::inr($totals['billed']) }}</dd><dd class="statement__hint">{{ $all->sum('invoices') }} {{ Str::plural('invoice', $all->sum('invoices')) }}, with GST</dd></div>
            <div><dt>Your own costs</dt><dd class="statement__value money">{{ Money::inr($totals['office']) }}</dd><dd class="statement__hint">Salary, rent and all other expenses</dd></div>
            <div><dt>Left after all costs</dt><dd class="statement__value money {{ $totals['left'] < 0 ? 'is-minus' : '' }}">{{ Money::inr($totals['left']) }}</dd><dd class="statement__hint">Profit from customers minus your own costs</dd></div>
        </dl>

        @if ($best)
            <section class="panel perf-best" aria-label="Best customers">
                @foreach ($best as $label => [$icon, $row, $text])
                    <div>
                        <span class="tone tone--muted" aria-hidden="true"><i class="{{ $icon }}"></i></span>
                        <div>
                            <small>{{ $label }}</small>
                            @if ($url = $open($row['party'])) <a href="{{ $url }}" class="cell-title">{{ $row['party']->displayName() }}</a> @else <strong class="cell-title">{{ $row['party']->displayName() }}</strong> @endif
                            <span class="cell-sub">{{ $text($row) }}</span>
                        </div>
                    </div>
                @endforeach
            </section>

            <div class="dash-row">
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Top 5 by money paid</h2></div>
                    <div class="panel__body">@if ($bars('collected')->isEmpty()) <div class="empty">Nothing paid in these dates.</div> @else @include('partials.bars', ['bars' => $bars('collected'), 'color' => 'received']) @endif</div>
                </section>
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Top 5 by profit</h2></div>
                    <div class="panel__body">@if ($bars('profit')->isEmpty()) <div class="empty">No profit in these dates.</div> @else @include('partials.bars', ['bars' => $bars('profit'), 'color' => 'billed']) @endif</div>
                </section>
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Needs a look</h2></div>
                    <div class="panel__body">
                        @if ($loss->isEmpty() && $quiet->isEmpty())
                            <div class="empty"><i class="ri-checkbox-circle-line"></i>Nothing stands out.</div>
                        @else
                            <ul class="rows dash-reminders" tabindex="0" aria-label="Needs a look">
                                @foreach ($loss as $row)
                                    <li><div class="rows__main"><span class="cell-title">{{ $row['party']->displayName() }}</span><span class="cell-sub">Spent more than they paid</span></div><strong class="dash-side is-minus">{{ Money::inr($row['profit']) }}</strong></li>
                                @endforeach
                                @foreach ($quiet as $row)
                                    <li><div class="rows__main"><span class="cell-title">{{ $row['party']->displayName() }}</span><span class="cell-sub">No new invoice since</span></div><strong class="dash-side">{{ $row['last']->format('d M Y') }}</strong></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            </div>
        @endif
    @endunless

    <section class="panel">
        <div class="panel__head panel__head--ruled">
            <h2 class="panel__title">{{ $isVendors ? 'All vendors you paid' : 'All customers' }}</h2>
            @if (! $isVendors && $rows->count() > 1)
                <form method="GET" action="{{ route('performance.index') }}" class="dash-period">
                    @foreach ($keep as $name => $value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endforeach
                    <select name="sort" class="form-select" data-auto-submit aria-label="Sort by">
                        @foreach (PerformanceController::SORTS as $key => [$label]) <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option> @endforeach
                    </select>
                </form>
            @endif
        </div>

        @if ($rows->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-line-chart-line" aria-hidden="true"></i>
                <strong>Nothing in these dates</strong>
                <span>{{ $isVendors ? 'Vendors are listed here when an expense is paid to them.' : 'Customers are listed here when they are billed, pay, or cost you something.' }}</span>
            </div>
        @elseif ($isVendors)
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead><tr><th scope="col">Vendor</th><th scope="col" class="num">Payments</th><th scope="col" class="num">For customers</th><th scope="col">Last payment</th><th scope="col" class="num">Paid</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>@if ($url = $open($row['party'])) <a href="{{ $url }}" class="cell-title">{{ $row['party']->displayName() }}</a> @else <span class="cell-title">{{ $row['party']->displayName() }}</span> @endif <span class="cell-sub">{{ $row['party']->code() }}</span></td>
                                <td class="num">{{ $row['payments'] }}</td>
                                <td class="num">{{ $row['customers'] ?: '—' }}</td>
                                <td class="text-nowrap">{{ $row['last']->format('d M Y') }}</td>
                                <td class="num"><strong class="money">{{ Money::inr($row['paid']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row" colspan="4">Total</th><td class="num money">{{ Money::inr($rows->sum('paid')) }}</td></tr></tfoot>
                </table>
            </div>
            <p class="table-foot">Counts expenses where this vendor was chosen, or where "Paid to" is exactly their name.</p>
        @else
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead>
                        <tr>
                            <th scope="col">Customer</th>
                            <th scope="col" class="num">Billed</th>
                            <th scope="col" class="num">Collected</th>
                            <th scope="col" class="num">Spent</th>
                            <th scope="col" class="num">Profit</th>
                            <th scope="col" class="num">Margin</th>
                            <th scope="col" class="num">Owes today</th>
                            <th scope="col" class="num">Pays after</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>@if ($url = $open($row['party'])) <a href="{{ $url }}" class="cell-title">{{ $loop->iteration }}. {{ $row['party']->displayName() }}</a> @else <span class="cell-title">{{ $loop->iteration }}. {{ $row['party']->displayName() }}</span> @endif <span class="cell-sub">{{ $row['invoices'] ?: 'No' }} {{ Str::plural('invoice', $row['invoices']) }}</span></td>
                                <td class="num money">{{ $orDash($row['billed']) }}</td>
                                <td class="num money">{{ $orDash($row['collected']) }}</td>
                                <td class="num money">{{ $orDash($row['spent']) }}</td>
                                <td class="num"><strong class="money {{ $row['profit'] < 0 ? 'is-minus' : '' }}">{{ Money::inr($row['profit']) }}</strong></td>
                                <td class="num">{{ $margin($row['margin']) }}</td>
                                <td class="num money">{{ $orDash($row['due']) }}</td>
                                <td class="num text-nowrap">{{ $days($row['days']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            @foreach (['billed', 'collected', 'spent', 'profit'] as $key) <td class="num money">{{ Money::inr($totals[$key]) }}</td> @endforeach
                            <td class="num">{{ $totals['collected'] > $totals['gst'] ? round($totals['profit'] / ($totals['collected'] - $totals['gst']) * 100, 1) . '%' : '—' }}</td>
                            <td class="num money">{{ Money::inr($all->sum('due')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="table-foot">Profit is what was collected, minus the GST in it and what you spent on the customer. "Pays after" counts days from invoice to payment.@if ($totals['direct']) Collected includes customer payments entered straight into a bank account under the customer's name. The GST in those is not known, so it is not taken off.@endif</p>
        @endif
    </section>

    @if ($seller && $rows->isNotEmpty())
        <div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
            @include('reports.paper', [
                'heading' => 'Performance', 'under' => $isVendors ? 'Vendors' : 'Customers', 'what' => 'report', 'size' => 'paper__names',
                'facts' => ['Period' => $period->label()] + ($isVendors
                    ? ['Vendors' => $rows->count(), 'Payments' => $rows->sum('payments'), 'Paid' => Money::inr($rows->sum('paid'))]
                    : ['Collected' => Money::inr($totals['collected']), 'Spent' => Money::inr($totals['spent']), 'Profit' => Money::inr($totals['profit'])]),
                'account' => ['Branch', $branch->name ?? 'All branches', []],
                'columns' => $isVendors
                    ? ['Vendor' => false, 'Payments' => true, 'For customers' => true, 'Last payment' => false, 'Paid' => true]
                    : ['Customer' => false, 'Billed' => true, 'Collected' => true, 'Spent' => true, 'Profit' => true, 'Margin' => true, 'Owes today' => true],
                'rows' => $rows->map(fn ($r) => $isVendors
                    ? [$r['party']->displayName(), $r['payments'], $r['customers'] ?: '—', $r['last']->format('d M Y'), Money::inr($r['paid'])]
                    : [$r['party']->displayName(), $orDash($r['billed']), $orDash($r['collected']), $orDash($r['spent']), Money::inr($r['profit']), $margin($r['margin']), $orDash($r['due'])])->all(),
                'foot' => $isVendors
                    ? ['Total', $rows->sum('payments'), '', '', Money::inr($rows->sum('paid'))]
                    : ['Total', Money::inr($totals['billed']), Money::inr($totals['collected']), Money::inr($totals['spent']), Money::inr($totals['profit']), '', Money::inr($all->sum('due'))],
                'empty' => 'Nothing in these dates.',
                'explain' => ['How to read this', $isVendors ? 'What was paid to each vendor in these dates.' : 'Profit is what was collected, minus the GST in it and what was spent on the customer. What a customer owes is as of today.'],
                'sums' => $isVendors ? ['Paid' => Money::inr($rows->sum('paid'))] : ['Profit from customers' => Money::inr($totals['profit']), 'Own costs' => Money::inr($totals['office']), 'Left after all costs' => Money::inr($totals['left'])],
            ])
        </div>
    @endif
@endsection
