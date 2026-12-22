@php
    // Empty details are left out.
    $cards = array_filter([
        'Bank details' => $account->isCash() ? null : [
            'Bank' => $account->bank_name,
            'Account holder' => $account->holder,
            'Account number' => $account->maskedNumber(),
            'IFSC code' => $account->ifsc,
            'Bank\'s branch' => $account->bank_branch,
            'UPI ID' => $account->upi_id,
            'UPI mobile number' => $account->upi_number,
            'Limit' => $account->overdraft_limit !== null ? \App\Support\Money::inr($account->overdraft_limit) : null,
            'Bill made on' => $account->isCard() ? 'Day ' . $account->billDay() . ' of every month' : null,
        ],
        'Opening balance' => [
            'Balance' => \App\Support\Money::inr($account->opening_balance),
            'On date' => $account->opening_date->format('d M Y'),
        ],
    ]);
@endphp

<div class="party-grid">
    <div class="party-grid__col">
        @foreach ($cards as $title => $facts)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">{{ $title }}</h2></div>
                <dl class="facts">
                    @foreach (array_filter($facts, fn ($v) => filled($v)) as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>
    <div class="party-grid__col">
        <section class="panel">
            <div class="panel__head"><h2 class="panel__title">Branches</h2></div>
            <ul class="party-list">
                @foreach ($account->branches as $branch)
                    <li><span class="is-main">{{ $branch->name }}</span><span class="code-tag">{{ $branch->code }}</span></li>
                @endforeach
            </ul>
        </section>
        @if ($account->notes)
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Notes</h2></div>
                <p class="party-notes">{{ $account->notes }}</p>
            </section>
        @endif
    </div>
</div>
