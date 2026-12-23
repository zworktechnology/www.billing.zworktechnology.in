@extends('layouts.app')

@section('title', $party->displayName())

@php
    $terms = \App\Models\Party::PAYMENT_DAYS[$party->payment_days] ?? $party->payment_days . ' days';
    $figures = $isVendor
        ? ($paid ? [
            'Paid in total' => [\App\Support\Money::inr($paid['total']), $paid['payments'] ? $paid['payments'] . ' ' . \Illuminate\Support\Str::plural('payment', $paid['payments']) : 'No payments yet'],
            'This financial year' => [\App\Support\Money::inr($paid['year']), 'Since 1 April'],
            'Last payment' => [$paid['last']?->format('d M Y') ?? '—', $paid['last'] ? ($paid['last']->isToday() ? 'Today' : (int) $paid['last']->diffInDays(today()) . ' ' . \Illuminate\Support\Str::plural('day', (int) $paid['last']->diffInDays(today())) . ' ago') : 'Not paid yet'],
        ] : [])
        : [
            'Invoiced' => [\App\Support\Money::inr($money['invoiced']), $money['invoiced'] ? 'Tax and non tax invoices' : 'No invoices yet'],
            'Received' => [\App\Support\Money::inr($money['received']), match (true) {
                $money['advance'] > 0 => \App\Support\Money::inr($money['advance']) . ' of it is advance',
                $money['received'] > 0 => 'All used',
                default => 'No payments yet',
            }],
            'Balance due' => [\App\Support\Money::inr($money['balance']), implode(', ', array_filter([$money['unpaid'] ? $money['unpaid'] . ' unpaid ' . \Illuminate\Support\Str::plural('invoice', $money['unpaid']) : null, $money['old'] > 0 ? 'old balance ' . \App\Support\Money::inr($money['old']) : null])) ?: 'Nothing due'],
        ];
    $figures += $isVendor
        ? ['Payment terms' => [$terms, $party->tds_percent !== null ? 'TDS ' . (float) $party->tds_percent . '%' : 'No TDS']]
        : ['Credit limit' => [$party->credit_limit !== null ? \App\Support\Money::inr($party->credit_limit) : 'No limit', $terms]];
@endphp

@section('header')
    @include('parties.header')
@endsection

@section('content')
    @if ($performance) @include($isVendor ? 'parties.money-vendor' : 'parties.money') @endif
    @include($model ? 'parties.tabs.invoices' : 'parties.tabs.' . $tab)
@endsection
