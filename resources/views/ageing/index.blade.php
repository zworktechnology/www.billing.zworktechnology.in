@extends('layouts.app')

@use('App\Support\Ageing')
@use('App\Support\DocumentLink')
@use('App\Support\Money')

@section('title', $party ? $party->displayName() : 'Ageing')
@section('subtitle', ($party ? 'Unpaid invoices' : 'How long unpaid invoices are waiting') . ', on ' . $date->format('d M Y') . ', ' . ($branch ? $branch->name : 'all branches') . '.')

@include('billing.paper-assets')

@php
    $totals = $ageing->totals();
    $overdue = round($ageing->due() - $totals['current'], 2);
    $keep = array_filter(['branch' => $branch?->uid, 'date' => $date->isToday() ? null : $date->format('Y-m-d')]);
    $link = fn (array $change = []) => route('ageing.index', $change + $keep);
    $mayOpenLedger = auth()->user()->can('reports.ledger');
    $rows = $party ? $ageing->bills : $ageing->customers();
    $waiting = fn (int $days) => $days > 0 ? $days . ' ' . Str::plural('day', $days) : 'Not due yet';
    $orDash = fn (float $n) => $n ? Money::inr($n) : '—';
    $fileName = 'Ageing ' . ($party ? $party->displayName() . ' ' : '') . $date->format('d-m-Y');
@endphp

@if ($seller)
    @section('actions')
        <div class="d-flex flex-wrap gap-2">
            @if ($party) <a href="{{ $link() }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All customers</a> @endif
            @include('reports.actions')
        </div>
    @endsection
@endif

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('ageing.index') }}" class="filters" data-filters>
            <div class="toolbar__filters filters__row filters__row--wide">
                <select name="customer" class="form-select" data-auto-submit data-search-hint="Name, code or mobile" data-empty="No customer found" aria-label="Customer">
                    <option value="">All customers</option>
                    @foreach ($customers as $c)
                        <option value="{{ $c->uid }}" data-note="{{ implode(' · ', array_filter([$c->code(), $c->city])) }}" data-search="{{ $c->name }} {{ $c->mobile }}" @selected($party?->is($c))>{{ $c->displayName() }}</option>
                    @endforeach
                </select>
                @if ($branches->count() > 1)
                    <select name="branch" class="form-select" data-auto-submit aria-label="Branch">
                        <option value="">All branches</option>
                        @foreach ($branches as $b) <option value="{{ $b->uid }}" @selected($branch?->is($b))>{{ $b->name }}</option> @endforeach
                    </select>
                @endif
                <div class="filters__dates">
                    <span>As on</span>
                    <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="form-control" aria-label="As on date">
                    <button type="submit" class="btn btn-primary btn-sm">Show</button>
                </div>
            </div>
        </form>

        @if ($rows->isNotEmpty())
            <p class="filters__sums">
                <span>To receive <strong class="money">{{ Money::inr($ageing->due()) }}</strong></span>
                <span>Overdue <strong class="money">{{ Money::inr($overdue) }}</strong></span>
                <span>Over 90 days <strong class="money">{{ Money::inr($totals['older']) }}</strong></span>
                <span>Advance <strong class="money">{{ Money::inr($ageing->advance()) }}</strong></span>
            </p>
        @endif

        @if ($rows->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-hourglass-line" aria-hidden="true"></i>
                <strong>Nothing to receive</strong>
                <span>{{ $party ? $party->displayName() . ' has no unpaid invoices.' : 'Unpaid invoices will be listed here by how long they are waiting.' }}</span>
            </div>
        @elseif ($party)
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead>
                        <tr>
                            <th scope="col">Invoice</th>
                            <th scope="col">Date</th>
                            <th scope="col">Due date</th>
                            <th scope="col">Branch</th>
                            <th scope="col">Waiting</th>
                            <th scope="col" class="num">Total</th>
                            <th scope="col" class="num">Received</th>
                            <th scope="col" class="num">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as ['bill' => $bill, 'number' => $number, 'label' => $label, 'days' => $days, 'bucket' => $bucket, 'balance' => $balance, 'date' => $day, 'due_date' => $due, 'branch' => $where, 'total' => $sum, 'received' => $got])
                            <tr>
                                <td class="text-nowrap">@if ($bill && auth()->user()->can($bill::MODULE . '.view')) <a href="{{ DocumentLink::to('show', $bill) }}" class="cell-title">{{ $number }}</a> @else <span class="cell-title">{{ $number }}</span> @endif <span class="cell-sub">{{ $label }}</span></td>
                                <td class="text-nowrap">{{ $day->format('d M Y') }}</td>
                                <td class="text-nowrap">{{ $due?->format('d M Y') ?? '—' }}</td>
                                <td><span class="code-tag" title="{{ $where->name }}">{{ $where->code }}</span></td>
                                <td><span class="chip {{ ['current' => 'chip--ok', 'd30' => 'chip--info', 'd60' => 'chip--warn'][$bucket] ?? 'chip--danger' }}">{{ $waiting($days) }}</span></td>
                                <td class="num money">{{ Money::inr($sum) }}</td>
                                <td class="num money">{{ Money::inr($got) }}</td>
                                <td class="num"><strong class="money">{{ Money::inr($balance) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row" colspan="7">Total to receive</th><td class="num money">{{ Money::inr($ageing->due()) }}</td></tr></tfoot>
                </table>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead>
                        <tr>
                            <th scope="col">Customer</th>
                            @foreach (Ageing::BUCKETS as [$label]) <th scope="col" class="num">{{ $label }}</th> @endforeach
                            <th scope="col" class="num">To receive</th>
                            <th scope="col" class="num">Advance</th>
                            @if ($mayOpenLedger) <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th> @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td><a href="{{ $link(['customer' => $row['party']->uid]) }}" class="cell-title">{{ $row['party']->displayName() }}</a> <span class="cell-sub text-nowrap">{{ $row['invoices'] ? $row['invoices'] . ' unpaid ' . Str::plural('invoice', $row['invoices']) : ($row['due'] ? 'Old balance' : 'Only an advance') }}</span></td>
                                @foreach ($row['buckets'] as $key => $sum) <td @class(['num', 'money', 'is-minus' => $sum && $key === 'older'])>{{ $sum ? Money::inr($sum) : '—' }}</td> @endforeach
                                <td class="num"><strong class="money">{{ Money::inr($row['due']) }}</strong></td>
                                <td class="num money">{{ $row['advance'] ? Money::inr($row['advance']) : '—' }}</td>
                                @if ($mayOpenLedger) <td class="actions"><a href="{{ route('ledger.index', array_filter(['customer' => $row['party']->uid, 'branch' => $branch?->uid]) + ['period' => 'all']) }}" class="icon-btn-sm" title="Ledger" aria-label="Ledger of {{ $row['party']->displayName() }}"><i class="ri-book-2-line"></i></a></td> @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total</th>
                            @foreach ($totals as $sum) <td class="num money">{{ Money::inr($sum) }}</td> @endforeach
                            <td class="num money">{{ Money::inr($ageing->due()) }}</td>
                            <td class="num money">{{ Money::inr($ageing->advance()) }}</td>
                            @if ($mayOpenLedger) <td></td> @endif
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
        @if ($rows->isNotEmpty()) <p class="table-foot">Days count from the due date, or from the invoice date when there is none.</p> @endif
    </section>

    @if ($seller)
        <div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
            @include('reports.paper', [
                'heading' => 'Ageing', 'under' => $party ? 'Unpaid invoices' : 'All customers', 'what' => 'report', 'size' => 'paper__names',
                'facts' => ['As on' => $date->format('d M Y'), 'Overdue' => Money::inr($overdue), 'Advance' => Money::inr($ageing->advance()), 'To receive' => Money::inr($ageing->due())],
                'account' => $party
                    ? ['Account of', $party->displayName(), [$party->city, 'Customer code: ' . $party->code(), $branch?->name]]
                    : ['Branch', $branch->name ?? 'All branches', []],
                'columns' => $party
                    ? ['Invoice' => false, 'Date' => false, 'Due date' => false, 'Waiting' => false, 'Total' => true, 'Received' => true, 'Balance' => true]
                    : ['Customer' => false] + array_fill_keys(array_column(Ageing::BUCKETS, 0), true) + ['To receive' => true, 'Advance' => true],
                'rows' => $rows->map(fn ($r) => $party
                    ? [[$r['number'], $r['label']], $r['date']->format('d M Y'), $r['due_date']?->format('d M Y') ?? '—', $waiting($r['days']), Money::inr($r['total']), Money::inr($r['received']), Money::inr($r['balance'])]
                    : [$r['party']->displayName(), ...array_map($orDash, array_values($r['buckets'])), Money::inr($r['due']), $orDash($r['advance'])])->all(),
                'foot' => $party ? ['Total', '', '', '', '', '', Money::inr($ageing->due())] : ['Total', ...array_map(Money::inr(...), array_values($totals)), Money::inr($ageing->due()), Money::inr($ageing->advance())],
                'empty' => 'Nothing to receive.',
                'explain' => ['How to read this', 'Days count from the due date, or from the invoice date when there is none.'],
                'sums' => ['Not due yet' => Money::inr($totals['current']), 'Overdue' => Money::inr($overdue), 'To receive' => Money::inr($ageing->due())],
            ])
        </div>
    @endif
@endsection
