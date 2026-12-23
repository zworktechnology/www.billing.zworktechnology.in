{{-- The printed A4 ledger. Takes $ledger, $period, $party and $seller. --}}
@use('App\Support\Ledger')
@use('App\Support\Money')
@php($buyer = \App\Support\Letterhead::buyer($party))
<article class="paper" aria-label="Ledger of {{ $party->displayName() }}">
    @include('billing.paper-head', ['heading' => 'Ledger', 'under' => 'Statement of account'])

    <dl class="paper__facts">
        <div><dt>Period</dt><dd>{{ $period->label() }}</dd></div>
        <div><dt>Billed</dt><dd>{{ Money::inr($ledger->debit) }}</dd></div>
        <div><dt>Received</dt><dd>{{ Money::inr($ledger->credit) }}</dd></div>
        <div class="paper__due"><dt>{{ $ledger->closingLabel() }}</dt><dd>{{ Money::inr(abs($ledger->closing)) }}</dd></div>
    </dl>

    <div class="paper__parties">
        <div>
            <h3>From</h3>
            <p class="paper__name">M/s. {{ $seller['name'] }}</p>
            <p>{{ $seller['address'] }}</p>
        </div>
        <div>
            <h3>Account of</h3>
            <p class="paper__name">{{ $buyer['name'] }}</p>
            <p>{{ $buyer['address'] }}</p>
            <p>Customer code: {{ $party->code() }}</p>
        </div>
    </div>

    <table class="paper__items paper__ledger">
        <thead>
            <tr>
                <th>Date</th>
                <th>Details</th>
                <th class="is-num">Billed (Dr)</th>
                <th class="is-num">Received (Cr)</th>
                <th class="is-num">Balance</th>
            </tr>
        </thead>
        <tbody>
            @if ($ledger->from)
                <tr>
                    <td>{{ $ledger->from->format('d M Y') }}</td>
                    <td class="is-text" colspan="3">Opening balance</td>
                    <td class="is-num">{{ Ledger::side($ledger->opening) }}</td>
                </tr>
            @endif
            @forelse ($ledger->rows as $row)
                <tr>
                    <td>{{ $row['date']->format('d M Y') }}</td>
                    <td class="is-text">{{ $row['title'] }} {{ $row['document']?->number }}<small>{{ $row['note'] }}</small></td>
                    <td class="is-num">{{ $row['debit'] ? Money::inr($row['debit']) : '' }}</td>
                    <td class="is-num">{{ $row['credit'] ? Money::inr($row['credit']) : '' }}</td>
                    <td class="is-num">{{ Ledger::side($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td></td><td colspan="4">No invoices or payments in these dates.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="paper__sum">
        <div>
            <h3>How to read this</h3>
            <p>Dr is the amount to be paid by you. Cr is your advance with us.</p>
        </div>
        <dl>
            <div><dt>Opening balance</dt><dd>{{ Ledger::side($ledger->opening) }}</dd></div>
            <div><dt>Billed</dt><dd>{{ Money::inr($ledger->debit) }}</dd></div>
            <div><dt>Received</dt><dd>{{ Money::inr($ledger->credit) }}</dd></div>
            <div class="paper__net"><dt>{{ $ledger->closingLabel() }}</dt><dd>{{ Money::inr(abs($ledger->closing)) }}</dd></div>
        </dl>
    </div>

    <div class="paper__end"></div>

    @include('billing.paper-foot', ['what' => 'statement'])
</article>
