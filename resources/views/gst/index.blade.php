@extends('layouts.app')

@use('App\Support\Money')

@section('title', 'GST')
@section('subtitle', 'GSTIN ' . $registration->gstin)

@php
    $link = fn (string $to) => $to === 'returns' ? route('gst.index', $keep) : route('gst.tab', ['tab' => $to] + $keep);
    $csv = fn (string $sheet) => route('gst.download', ['sheet' => $sheet] + $keep);
    // Newest first
    $periods = $registration->periods()->values();
    $at = $periods->search(fn ($p) => $p['period'] === $period['period']);
    [$newer, $older] = [$periods->get($at - 1), $periods->get($at + 1)];
    $move = fn (array $to) => $tab === 'returns' ? route('gst.index', ['period' => $to['period']] + $keep) : route('gst.tab', ['tab' => $tab, 'period' => $to['period']] + $keep);
    $orDash = fn (float $n) => $n ? Money::inr($n) : '—';
    $fileName = 'GST ' . $period['label'] . ' ' . ['gstr-1' => 'sales', 'purchases' => 'purchases', 'gstr-3b' => 'tax to pay', 'returns' => ''][$tab];
@endphp

@if ($tab !== 'returns') @include('billing.paper-assets') @endif

@section('actions')
    <div class="gst-tools">
        <form method="GET" action="{{ $tab === 'returns' ? route('gst.index') : route('gst.tab', $tab) }}" class="gst-month">
            @if ($registrations->count() > 1)
                <select name="branch" class="form-select" data-auto-submit aria-label="GSTIN">
                    @foreach ($registrations as $r) <option value="{{ $r->key() }}" data-note="{{ $r->branches->pluck('name')->implode(', ') }}" @selected($r->gstin === $registration->gstin)>{{ $r->gstin }}</option> @endforeach
                </select>
            @else
                <input type="hidden" name="branch" value="{{ $keep['branch'] }}">
            @endif
            <div class="gst-month__pick">
                @if ($older) <a href="{{ $move($older) }}" title="{{ $older['label'] }}" aria-label="Earlier: {{ $older['label'] }}"><i class="ri-arrow-left-s-line"></i></a> @else <span aria-hidden="true"><i class="ri-arrow-left-s-line"></i></span> @endif
                <select name="period" class="form-select" data-auto-submit aria-label="Return period">
                    @foreach ($periods as $p) <option value="{{ $p['period'] }}" @selected($p['period'] === $period['period'])>{{ $p['label'] }}</option> @endforeach
                </select>
                @if ($newer) <a href="{{ $move($newer) }}" title="{{ $newer['label'] }}" aria-label="Later: {{ $newer['label'] }}"><i class="ri-arrow-right-s-line"></i></a> @else <span aria-hidden="true"><i class="ri-arrow-right-s-line"></i></span> @endif
            </div>
        </form>
        @unless ($composition)
            <a href="{{ route('gst.excel', $keep) }}" class="btn btn-outline"><i class="ri-file-excel-2-line"></i> Excel</a>
            @if ($tab !== 'returns') @include('reports.actions') @endif
        @endunless
    </div>
@endsection

@section('content')
    @unless ($composition)
        @php($payment = $return->payment())
        <dl class="panel statement">
            <div><dt>Sales without GST</dt><dd class="statement__value money">{{ Money::inr($return->output()['taxable']) }}</dd><dd class="statement__hint">{{ $return->sales()->count() }} tax {{ Str::plural('invoice', $return->sales()->count()) }}</dd></div>
            <div><dt>GST on sales</dt><dd class="statement__value money">{{ Money::inr($return->output()['tax']) }}</dd><dd class="statement__hint">Charged on tax invoices</dd></div>
            <div><dt>GST on purchases</dt><dd class="statement__value money">{{ Money::inr($return->credit()['tax']) }}</dd><dd class="statement__hint">Credit from {{ $return->purchases()->count() }} {{ Str::plural('expense', $return->purchases()->count()) }}</dd></div>
            <div><dt>GST to pay</dt><dd class="statement__value money">{{ Money::inr($payment['total']) }}</dd><dd class="statement__hint">After using the credit of this period</dd></div>
        </dl>
    @endunless

    @if (count($tabs) > 1)
        <nav class="settings-tabs" aria-label="GST pages">
            @foreach ($tabs as $key => [$label, $icon])
                <a href="{{ $link($key) }}" class="{{ $tab === $key ? 'is-active' : '' }}" @if ($tab === $key) aria-current="page" @endif><i class="{{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @if ($checks && in_array($tab, ['returns', 'gstr-1'], true))
        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Check before filing {{ $period['label'] }}</h2></div>
            <ul class="gst-checks">
                @foreach ($checks as $check)
                    <li>
                        <i class="ri-error-warning-line" aria-hidden="true"></i>
                        <div>
                            <strong>{{ $check['title'] }}</strong>
                            <span>{{ $check['note'] }}</span>
                            @if ($check['invoices']->isNotEmpty())
                                <span>@foreach ($check['invoices']->take(10) as $i) @can('tax-invoices.view')<a href="{{ route('tax-invoices.show', $i) }}">{{ $i->number }}</a>@else{{ $i->number }}@endcan{{ $loop->last ? '' : ', ' }}@endforeach{{ $check['invoices']->count() > 10 ? ' and ' . ($check['invoices']->count() - 10) . ' more' : '' }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('gst.tabs.' . $tab)
@endsection
