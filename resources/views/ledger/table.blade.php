{{-- One customer's ledger. Takes $ledger and, in the customer's page, that customer as $inside. --}}
@use('App\Support\DocumentLink')
@use('App\Support\Ledger')
@use('App\Support\Money')
@php($branches = collect($ledger->rows)->pluck('branch')->unique('id')->count() > 1)
<p class="filters__sums">
    <span>Opening <strong class="money">{{ Ledger::side($ledger->opening) }}</strong></span>
    <span>Billed <strong class="money">{{ Money::inr($ledger->debit) }}</strong></span>
    <span>Received <strong class="money">{{ Money::inr($ledger->credit) }}</strong></span>
    <span>{{ $ledger->closingLabel() }} <strong class="money">{{ Money::inr(abs($ledger->closing)) }}</strong></span>
</p>
<div class="table-responsive">
    <table class="data-table data-table--tight">
        <thead>
            <tr>
                <th scope="col">Date</th>
                <th scope="col">Details</th>
                <th scope="col">Number</th>
                @if ($branches) <th scope="col">Branch</th> @endif
                <th scope="col" class="num">Billed (Dr)</th>
                <th scope="col" class="num">Received (Cr)</th>
                <th scope="col" class="num">Balance</th>
            </tr>
        </thead>
        <tbody>
            @if ($ledger->from)
                <tr>
                    <td class="text-nowrap">{{ $ledger->from->format('d M Y') }}</td>
                    <td colspan="{{ $branches ? 5 : 4 }}"><span class="cell-title">Opening balance</span></td>
                    <td class="num text-nowrap"><strong class="money">{{ Ledger::side($ledger->opening) }}</strong></td>
                </tr>
            @endif
            @forelse ($ledger->rows as $row)
                <tr>
                    <td class="text-nowrap">{{ $row['date']->format('d M Y') }}</td>
                    <td><span class="cell-title">{{ $row['title'] }}{{ $row['debit'] && $row['document'] ? ' ' . $row['document']->number : '' }}</span> <span class="cell-sub text-break">{{ $row['note'] }}</span></td>
                    <td class="text-nowrap">@if (! $row['document']) — @elsecan($row['document']::MODULE . '.view') <a href="{{ DocumentLink::to('show', $row['document'], $inside ?? null) }}">{{ $row['document']->number }}</a> @else {{ $row['document']->number }} @endif</td>
                    @if ($branches) <td><span class="code-tag" title="{{ $row['branch']->name }}">{{ $row['branch']->code }}</span></td> @endif
                    <td class="num money">{{ $row['debit'] ? Money::inr($row['debit']) : '' }}</td>
                    <td class="num money is-plus">{{ $row['credit'] ? Money::inr($row['credit']) : '' }}</td>
                    <td class="num text-nowrap"><strong class="money">{{ Ledger::side($row['balance']) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="{{ $branches ? 7 : 6 }}" class="text-center text-muted">No invoices or payments in these dates.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th scope="row" colspan="{{ $branches ? 4 : 3 }}">Closing balance on {{ $ledger->to->format('d M Y') }}</th>
                <td class="num money">{{ Money::inr($ledger->debit) }}</td>
                <td class="num money">{{ Money::inr($ledger->credit) }}</td>
                <td class="num text-nowrap money">{{ Ledger::side($ledger->closing) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="table-foot">Dr is what {{ $ledger->party->displayName() }} owes you. Cr is their advance.</p>
