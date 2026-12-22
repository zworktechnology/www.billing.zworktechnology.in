@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Welcome back, ' . Str::before(trim($user->name) . ' ', ' ') . '.')

@php
    use App\Support\Money;
    $figures = $dashboard->figures();
    $chart = $dashboard->chart();
    $reminders = $dashboard->reminders();
    $spending = $dashboard->spending();
    $ageing = $dashboard->ageing();
    $banks = $dashboard->banks();
    $invoices = $dashboard->latestInvoices();
    $payments = $dashboard->latestPayments();
    $nothing = ! $figures && $reminders === null && ! $ageing && ! $banks;

    $new = array_filter([
        'Proforma invoice' => ['proformas', 'ri-draft-line'], 'Tax invoice' => ['tax-invoices', 'ri-bill-line'], 'Non tax invoice' => ['non-tax-invoices', 'ri-file-text-line'],
        'Payment receipt' => ['payment-receipts', 'ri-hand-coin-line'], 'Expense' => ['expenses', 'ri-shopping-bag-3-line'], 'Customer' => ['customers', 'ri-user-star-line'],
    ], fn ($n) => auth()->user()->can($n[0] . '.create'));
    $here = fn (string $which) => route('home', array_filter(['period' => request('period') ? $period->key : null, 'branch' => $which === 'this' ? 'this' : null]));
@endphp

@if (! $nothing)
    @section('actions')
        <div class="dash-tools">
            @if ($severalBranches)
                <nav class="seg" aria-label="Branch">
                    <a href="{{ $here('all') }}" class="{{ $only ? '' : 'is-active' }}" @unless ($only) aria-current="true" @endunless>All branches</a>
                    <a href="{{ $here('this') }}" class="{{ $only ? 'is-active' : '' }}" @if ($only) aria-current="true" @endif>{{ $branch->name }}</a>
                </nav>
            @endif
            <form method="GET" action="{{ route('home') }}">
                @if ($only) <input type="hidden" name="branch" value="this"> @endif
                <select name="period" class="form-select" data-auto-submit aria-label="Dates">
                    @if ($period->key === 'dates') <option value="dates" selected>{{ $period->label() }}</option> @endif
                    @foreach (Arr::except($period->choices(), 'dates') as $key => $label) <option value="{{ $key }}" @selected($period->key === (string) $key)>{{ $label }}</option> @endforeach
                </select>
            </form>
            @if ($new && $branch)
                <div class="dropdown">
                    <button type="button" class="btn btn-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="ri-add-line"></i> New</button>
                    <div class="dropdown-menu dropdown-menu-end app-menu">
                        @foreach ($new as $label => [$module, $icon]) <a class="dropdown-item" href="{{ route($module . '.create') }}"><i class="{{ $icon }}"></i> {{ $label }}</a> @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endsection
@endif

@section('content')
    @if ($nothing)
        <section class="panel"><div class="panel__body"><div class="empty"><i class="ri-lock-2-line"></i>Your role has no pages yet. Ask your administrator to add them.</div></div></section>
    @endif

    @if ($figures)
        <section class="panel dash-figures" aria-label="{{ $period->label() }}">
            @foreach ($figures as $key => $figure)
                <a href="{{ $figure['url'] }}">
                    <span>@if ($key !== 'due') <i class="dash-key dash-key--{{ $key }}" aria-hidden="true"></i> @endif{{ $figure['label'] }}</span>
                    <strong>{{ Money::inr($figure['value']) }}</strong>
                    <small>{{ $figure['note'] }}</small>
                </a>
            @endforeach
        </section>
    @endif

    <div class="dash-row">
        @if ($chart)
            <section class="panel dash-row__wide">
                <div class="panel__head">
                    <div>
                        <h2 class="panel__title">Money by month</h2>
                        <p class="panel__desc">{{ $chart['months'][0]['date']->format('M Y') }} to {{ last($chart['months'])['date']->format('M Y') }}</p>
                    </div>
                    <ul class="dash-legend">
                        @foreach ($chart['series'] as $key => $name) <li><i class="dash-key dash-key--{{ $key }}" aria-hidden="true"></i> {{ $name }}</li> @endforeach
                    </ul>
                </div>
                <div class="panel__body">@include('partials.month-chart')</div>
            </section>
        @endif

        @if ($reminders !== null)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">To do and coming up</h2></div>
                <div class="panel__body">
                    @if ($reminders)
                        <ul class="rows dash-reminders" @if (count($reminders) > 6) tabindex="0" aria-label="To do and coming up" @endif>
                            @foreach ($reminders as $r)
                                <li>
                                    <span class="tone tone--{{ $r['tone'] }}" aria-hidden="true"><i class="{{ $r['icon'] }}"></i></span>
                                    <div class="rows__main">@if ($r['url'])<a href="{{ $r['url'] }}" class="cell-title">{{ $r['title'] }}</a>@else<strong class="cell-title">{{ $r['title'] }}</strong>@endif<span class="cell-sub">{{ $r['note'] }}</span></div>
                                    <strong class="dash-side">{{ $r['side'] }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="empty"><i class="ri-checkbox-circle-line"></i>Nothing to do right now.</div>
                    @endif
                </div>
            </section>
        @endif
    </div>

    <div class="dash-row">
        @if ($ageing)
            <section class="panel">
                <div class="panel__head">
                    <div><h2 class="panel__title">Waiting for payment</h2><p class="panel__desc">{{ Money::inr($ageing['due']) }} today, by days late</p></div>
                    <a href="{{ $dashboard->report('ageing.index') }}" class="dash-more">Ageing</a>
                </div>
                <div class="panel__body">
                    @if ($ageing['due'] > 0)
                        @include('partials.bars', ['bars' => $ageing['buckets'], 'color' => 'billed'])
                    @else
                        <div class="empty"><i class="ri-checkbox-circle-line"></i>Every invoice is paid.</div>
                    @endif
                </div>
            </section>
            @if ($ageing['customers']->isNotEmpty())
                <section class="panel">
                    <div class="panel__head"><div><h2 class="panel__title">Who owes the most</h2><p class="panel__desc">Unpaid invoices today</p></div></div>
                    <div class="panel__body">
                        <ul class="rows">
                            @foreach ($ageing['customers'] as $row)
                                <li>
                                    <div class="rows__main"><a href="{{ $dashboard->report('ageing.index', ['customer' => $row['party']->uid]) }}" class="cell-title text-truncate">{{ $row['party']->displayName() }}</a><span class="cell-sub">{{ $row['invoices'] }} {{ Str::plural('invoice', $row['invoices']) }}</span></div>
                                    <strong class="dash-side">{{ Money::inr($row['due']) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif
        @endif

        @if ($spending !== null)
            <section class="panel">
                <div class="panel__head">
                    <div><h2 class="panel__title">What was spent on</h2><p class="panel__desc">{{ $period->choices()[$period->key] === 'Choose dates' ? $period->label() : $period->choices()[$period->key] }}</p></div>
                    <a href="{{ $figures['spent']['url'] }}" class="dash-more">Expenses</a>
                </div>
                <div class="panel__body">
                    @if ($spending->isNotEmpty())
                        @include('partials.bars', ['bars' => $spending, 'color' => 'spent'])
                    @else
                        <div class="empty"><i class="ri-shopping-bag-3-line"></i>No expenses in these dates.</div>
                    @endif
                </div>
            </section>
        @endif
    </div>

    <div class="dash-row">
        @if ($banks)
            <section class="panel">
                <div class="panel__head">
                    <div><h2 class="panel__title">Bank and cash</h2><p class="panel__desc">{{ Money::inr($banks['available']) }} today, without credit cards</p></div>
                    <a href="{{ route('banks.index', ['branch' => $only ? 'this' : 'all']) }}" class="dash-more">Accounts</a>
                </div>
                <div class="panel__body">
                    @if ($banks['accounts']->isEmpty())
                        <div class="empty"><i class="ri-bank-line"></i>No bank accounts yet.</div>
                    @else
                        <ul class="rows">
                            @foreach ($banks['accounts'] as $account)
                                @php $balance = $account->balance(); @endphp
                                <li>
                                    <div class="rows__main"><a href="{{ route('banks.show', $account) }}" class="cell-title text-truncate">{{ $account->name }}</a><span class="cell-sub">{{ $account->isCard() && $balance < 0 ? 'Credit card, to pay' : $account::TYPES[$account->type] }}</span></div>
                                    <strong class="dash-side {{ $balance < 0 ? 'text-danger' : '' }}">{{ Money::inr($balance) }}</strong>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endif

        @foreach (array_filter(['Latest invoices' => $invoices, 'Latest payments' => $payments], fn ($l) => $l !== null) as $title => $documents)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">{{ $title }}</h2></div>
                <div class="panel__body">
                    @if ($documents->isEmpty())
                        <div class="empty"><i class="{{ $title === 'Latest payments' ? 'ri-hand-coin-line' : 'ri-bill-line' }}"></i>Nothing here yet.</div>
                    @else
                        <ul class="rows">
                            @foreach ($documents as $document)
                                <li>
                                    <div class="rows__main"><a href="{{ route($document::MODULE . '.show', $document) }}" class="cell-title text-truncate">{{ $document->party->displayName() }}</a><span class="cell-sub text-truncate">{{ $document->number }}, {{ ($document->invoice_date ?? $document->receipt_date)->format('d M Y') }}</span></div>
                                    <div class="dash-side">
                                        <strong>{{ Money::inr($document->net ?? $document->amount) }}</strong>
                                        @if ($title === 'Latest invoices') @include('billing.status') @else <span class="cell-sub">{{ $document->methodLabel() }}</span> @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
@endsection
