{{-- The printed A4 voucher. Takes $expense, $seller and $method. --}}
@use('App\Support\Money')
<article class="paper" aria-label="Expense voucher">
    @include('billing.paper-head', ['heading' => 'Expense Voucher', 'under' => $expense->typeLabel()])

    <dl class="paper__facts paper__facts--wrap">
        <div><dt>Date</dt><dd>{{ $expense->expense_date->format('d M Y') }}</dd></div>
        <div><dt>Paid from</dt><dd>{{ $expense->account->name }}</dd></div>
        @if ($method) <div><dt>Paid by</dt><dd>{{ $method }}</dd></div> @endif
        @if ($expense->reference) <div><dt>Bill or reference</dt><dd>{{ $expense->reference }}</dd></div> @endif
        <div class="paper__due"><dt>Amount paid</dt><dd>{{ Money::inr($expense->amount) }}</dd></div>
    </dl>

    <div class="paper__parties">
        <div>
            <h3>Paid by</h3>
            <p class="paper__name">M/s. {{ $seller['name'] }}</p>
            <p>{{ $seller['address'] }}</p>
        </div>
        @if ($expense->payee())
            <div>
                <h3>Paid to</h3>
                <p class="paper__name">{{ $expense->payee() }}</p>
                @if ($expense->paid_to && $expense->vendor) <p>Vendor: {{ $expense->vendor->displayName() }}</p> @endif
            </div>
        @endif
    </div>

    <table class="paper__items">
        <thead><tr><th>#</th><th class="is-text">Details</th><th class="is-num">Amount</th></tr></thead>
        <tbody>
            <tr>
                <td>1</td>
                <td class="is-text">{{ $expense->subject() ?? $expense->description ?? $expense->typeLabel() }}@if ($expense->subject() && $expense->description)<small>{{ $expense->description }}</small>@endif</td>
                <td class="is-num">{{ Money::inr($expense->amount) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="paper__sum">
        <div>
            <h3>Amount in words</h3>
            <p>{{ \App\Support\AmountInWords::money((string) $expense->amount) }}</p>
        </div>
        <dl><div class="paper__net"><dt>Total paid</dt><dd>{{ Money::inr($expense->amount) }}</dd></div></dl>
    </div>

    <div class="paper__end"><div class="paper__marks"><span>Prepared by</span><span>Approved by</span><span>Received by</span></div></div>

    @include('billing.paper-foot', ['what' => 'voucher'])
</article>
