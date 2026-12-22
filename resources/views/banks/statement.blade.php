@extends('layouts.app')

@use('App\Models\BankEntry')
@use('App\Support\Money')

@section('title', 'Bank statement')
@section('subtitle', $account->name . ', ' . $statement->label() . '.')

@include('billing.paper-assets')
@php($fileName = 'Statement ' . $account->name . ' ' . $statement->from->format('d-m-Y') . ' to ' . $statement->to->format('d-m-Y'))

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('banks.show', $account) }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> {{ Str::limit($account->name, 24) }}</a>
        @include('reports.actions')
    </div>
@endsection

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('banks.statement', $account) }}" class="filters border-0" data-filters>
            <div class="toolbar__filters filters__row filters__row--wide">@include('partials.period')</div>
        </form>
    </section>

    <div class="paper-frame paper-frame--middle" data-paper-frame>
        @include('reports.paper', [
            'heading' => $account->isCash() ? 'Cash Statement' : ($account->isCard() ? 'Card Statement' : 'Bank Statement'), 'under' => $account->name, 'what' => 'statement', 'size' => 'paper__ledger',
            'facts' => ['Period' => $statement->label(), 'Money in' => Money::inr($statement->in), 'Money out' => Money::inr($statement->out), 'Closing balance' => Money::inr($statement->closing)],
            'account' => ['Account', $account->name, [
                \App\Models\BankAccount::TYPES[$account->type],
                trim($account->bank_name . ' ' . $account->maskedNumber()),
                $account->ifsc ? 'IFSC: ' . $account->ifsc : null,
            ]],
            'columns' => ['Date' => false, 'Details' => false, 'Money in' => true, 'Money out' => true, 'Balance' => true],
            'rows' => [
                [$statement->from->format('d M Y'), 'Opening balance', '', '', Money::inr($statement->opening)],
                ...array_map(fn ($r) => [
                    $r['entry']->entry_date->format('d M Y'),
                    [$r['entry']->title(), implode(' · ', array_filter([$r['entry']->note(), BankEntry::METHODS[$r['entry']->method] ?? null, $r['entry']->reference]))],
                    $r['in'] ? Money::inr($r['in']) : '', $r['out'] ? Money::inr($r['out']) : '', Money::inr($r['balance']),
                ], $statement->rows),
            ],
            'explain' => ['Transactions', count($statement->rows) . ' in these dates'],
            'sums' => ['Opening balance' => Money::inr($statement->opening), 'Money in' => Money::inr($statement->in), 'Money out' => Money::inr($statement->out), 'Closing balance' => Money::inr($statement->closing)],
        ])
    </div>
@endsection
