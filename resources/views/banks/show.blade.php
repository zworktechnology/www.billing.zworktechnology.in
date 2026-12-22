@extends('layouts.app')

@section('title', $account->name)

@php
    use App\Support\Money;
    $floor = $account->floor();
    $hint = match (true) {
        $floor !== null && $balance < $floor => $account->mayOwe() ? ucfirst($account->belowFloor()) : 'Below zero, check the entries',
        $account->mayOwe() && $account->overdraft_limit !== null => Money::inr($balance - $floor) . ' left to use',
        default => 'As of today',
    };
@endphp

@section('header')
    <section class="panel party-hero" aria-label="Bank account">
        <div class="party-hero__top">
            <div class="party-id">
                <span class="party-id__badge" aria-hidden="true"><i class="{{ $account->isCash() ? 'ri-wallet-3-line' : ($account->isCard() ? 'ri-bank-card-line' : 'ri-bank-line') }}"></i></span>
                <div>
                    <h1 class="page-title">{{ $account->name }}</h1>
                    <div class="party-id__meta">
                        <span>{{ \App\Models\BankAccount::TYPES[$account->type] }}</span>
                        @if ($account->bank_name) <span>{{ trim($account->bank_name . ' ' . $account->maskedNumber()) }}</span> @endif
                        <span class="chip {{ $account->is_active ? 'chip--ok' : 'chip--muted' }}">{{ $account->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                </div>
            </div>
            <div class="party-hero__actions">
                <a href="{{ route('banks.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All accounts</a>
                @can('banks.update')
                    <a href="{{ route('banks.edit', $account) }}" class="btn btn-outline"><i class="ri-pencil-line"></i> Edit</a>
                @endcan
                @if ($account->is_active && $account->isCard())
                    @can('bank-entries.create')
                        <a href="{{ route('bank-entries.create', ['type' => 'transfer', 'to' => $account->uid]) }}" class="btn btn-primary"><i class="ri-arrow-left-right-line"></i> {{ $card->due > 0 ? 'Pay the bill' : 'Pay this card' }}</a>
                    @endcan
                @elseif ($account->is_active)
                    @can('bank-entries.create')
                        <a href="{{ route('bank-entries.create', ['account' => $account->uid]) }}" class="btn btn-primary"><i class="ri-add-line"></i> New entry</a>
                    @endcan
                @endif
            </div>
        </div>
        @if ($card)
        <dl class="statement statement--3">
            <div>
                <dt>Bill to pay</dt>
                <dd class="statement__value money">{{ Money::inr($card->due) }}</dd>
                <dd class="statement__hint">{{ $card->bills ? 'Bill of ' . $card->bills[0]['date']->format('d M Y') . ($card->due > 0 ? '' : ($card->bills[0]['amount'] > 0 ? ', paid' : ', nothing to pay')) : 'No bill yet' }}</dd>
            </div>
            <div>
                <dt>Not billed yet</dt>
                <dd class="statement__value money">{{ Money::inr($card->unbilled) }}</dd>
                <dd class="statement__hint">Next bill on {{ $card->next->format('d M Y') }}</dd>
            </div>
            <div>
                <dt>{{ $card->available === null ? 'Owed in all' : 'Limit left' }}</dt>
                <dd class="statement__value money {{ $card->available < 0 ? 'is-minus' : '' }}">{{ Money::inr($card->available ?? $card->owed) }}</dd>
                <dd class="statement__hint">{{ $card->available === null ? 'Enter the limit under Edit to see what is left' : ($card->available < 0 ? 'Over its card limit' : Money::inr($card->owed) . ' of ' . Money::inr($account->overdraft_limit) . ' used') }}</dd>
            </div>
        </dl>
        @else
        <dl class="statement statement--3">
            <div>
                <dt>Balance</dt>
                <dd class="statement__value money {{ $balance < 0 ? 'is-minus' : '' }}">{{ Money::inr($balance) }}</dd>
                <dd class="statement__hint">{{ $hint }}</dd>
            </div>
            <div>
                <dt>Money in</dt>
                <dd class="statement__value money">{{ Money::inr($month['in']) }}</dd>
                <dd class="statement__hint">{{ today()->format('F Y') }}</dd>
            </div>
            <div>
                <dt>Money out</dt>
                <dd class="statement__value money">{{ Money::inr($month['out']) }}</dd>
                <dd class="statement__hint">{{ today()->format('F Y') }}</dd>
            </div>
        </dl>
        @endif
    </section>

    <nav class="settings-tabs" aria-label="Bank account pages">
        @foreach ($tabs as $key => [$label, $icon])
            <a href="{{ $key === 'transactions' ? route('banks.show', $account) : route('banks.tab', [$account, $key]) }}"
                class="{{ $tab === $key ? 'is-active' : '' }}" @if ($tab === $key) aria-current="page" @endif><i class="{{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
        @endforeach
    </nav>
@endsection

@section('content')
    @include('banks.tabs.' . $tab)
@endsection
