@extends('layouts.app')

@use('App\Support\Ledger')
@use('App\Support\Money')

@section('title', $party ? $party->displayName() : 'Ledger')
@section('subtitle', ($party ? 'Ledger, ' : 'What every customer was billed and paid, ') . $period->label() . ', ' . ($branch ? $branch->name : 'all branches') . '.')

@include('billing.paper-assets')

@php
    $keep = array_filter(['branch' => $branch?->uid]) + $period->query();
    $fileName = 'Ledger ' . ($party ? $party->displayName() . ' ' : '') . $period->fileLabel();
    $total = $party ? null : ['opening' => $rows->sum('opening'), 'debit' => $rows->sum('debit'), 'credit' => $rows->sum('credit'), 'closing' => $rows->sum('closing')];
    $total = $total ? array_map(fn ($n) => round((float) $n, 2), $total) : null;
@endphp

@if ($seller)
    @section('actions')
        <div class="d-flex flex-wrap gap-2">
            @if ($party) <a href="{{ route('ledger.index', $keep) }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All customers</a> @endif
            @include('reports.actions')
        </div>
    @endsection
@endif

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('ledger.index') }}" class="filters" data-filters>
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
                @include('partials.period')
            </div>
        </form>

        @if ($party)
            @include('ledger.table')
        @elseif ($rows->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-book-2-line" aria-hidden="true"></i>
                <strong>Nothing in these dates</strong>
                <span>Customers you billed or who paid you will be listed here. Try other dates.</span>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead>
                        <tr>
                            <th scope="col">Customer</th>
                            <th scope="col" class="num">Opening</th>
                            <th scope="col" class="num">Billed (Dr)</th>
                            <th scope="col" class="num">Received (Cr)</th>
                            <th scope="col" class="num">Balance</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($open = route('ledger.index', ['customer' => $row['party']->uid] + $keep))
                            <tr>
                                <td><a href="{{ $open }}" class="cell-title">{{ $row['party']->displayName() }}</a> <span class="cell-sub">{{ implode(' · ', array_filter([$row['party']->code(), $row['party']->city])) }}</span></td>
                                <td class="num money text-nowrap">{{ $row['opening'] ? Ledger::side($row['opening']) : '—' }}</td>
                                <td class="num money">{{ $row['debit'] ? Money::inr($row['debit']) : '—' }}</td>
                                <td class="num money is-plus">{{ $row['credit'] ? Money::inr($row['credit']) : '—' }}</td>
                                <td class="num text-nowrap"><strong class="money">{{ Ledger::side($row['closing']) }}</strong></td>
                                <td class="actions"><a href="{{ $open }}" class="icon-btn-sm" title="Statement" aria-label="Statement of {{ $row['party']->displayName() }}"><i class="ri-eye-line"></i></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Total of {{ $rows->count() }} {{ Str::plural('customer', $rows->count()) }}</th>
                            <td class="num money text-nowrap">{{ Ledger::side($total['opening']) }}</td>
                            <td class="num money">{{ Money::inr($total['debit']) }}</td>
                            <td class="num money">{{ Money::inr($total['credit']) }}</td>
                            <td class="num money text-nowrap">{{ Ledger::side($total['closing']) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="table-foot">Dr is what a customer owes you. Cr is their advance. Open a customer to see every invoice and payment.</p>
        @endif
    </section>

    @if ($seller)
        <div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
            @if ($party)
                @include('ledger.paper')
            @else
                @include('reports.paper', [
                    'heading' => 'Ledger', 'under' => 'All customers', 'what' => 'report', 'size' => 'paper__names',
                    'facts' => ['Period' => $period->label(), 'Billed' => Money::inr($total['debit']), 'Received' => Money::inr($total['credit']), 'Balance' => Ledger::side($total['closing'])],
                    'account' => ['Branch', $branch->name ?? 'All branches', []],
                    'columns' => ['Customer' => false, 'Opening' => true, 'Billed (Dr)' => true, 'Received (Cr)' => true, 'Balance' => true],
                    'rows' => $rows->map(fn ($r) => [[$r['party']->displayName(), $r['party']->code()], Ledger::side($r['opening']), Money::inr($r['debit']), Money::inr($r['credit']), Ledger::side($r['closing'])])->all(),
                    'foot' => ['Total', Ledger::side($total['opening']), Money::inr($total['debit']), Money::inr($total['credit']), Ledger::side($total['closing'])],
                    'empty' => 'Nothing was billed or received in these dates.',
                    'explain' => ['How to read this', 'Dr is what a customer owes. Cr is their advance.'],
                    'sums' => ['Opening' => Ledger::side($total['opening']), 'Billed' => Money::inr($total['debit']), 'Received' => Money::inr($total['credit']), 'Balance' => Ledger::side($total['closing'])],
                ])
            @endif
        </div>
    @endif
@endsection
