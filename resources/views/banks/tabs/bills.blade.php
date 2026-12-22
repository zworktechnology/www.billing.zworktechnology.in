@use('App\Support\CardBills')
@use('App\Support\Money')

<section class="panel">
    <p class="filters__sums">
        <span>The bill is made on day <strong>{{ $account->billDay() }}</strong> of every month</span>
        <span>Next bill <strong>{{ $card->next->format('d M Y') }}</strong></span>
        <span>Not billed yet <strong class="money">{{ Money::inr($card->unbilled) }}</strong></span>
    </p>

    @if (! $card->bills)
        <div class="empty empty--lg">
            <i class="ri-file-list-3-line" aria-hidden="true"></i>
            <strong>No bill yet</strong>
            <span>The first one is made on {{ $card->next->format('d M Y') }}, with everything spent until the day before.</span>
        </div>
    @else
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead>
                    <tr>
                        <th scope="col">Bill date</th>
                        <th scope="col">Spent between</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="num">Spent</th>
                        <th scope="col" class="num">Bill</th>
                        <th scope="col" class="num">Paid</th>
                        <th scope="col" class="num">Left to pay</th>
                        <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($card->bills as $bill)
                        @php
                            [$status, $colour] = CardBills::status($bill);
                            $dates = ['from' => $bill['from']->format('Y-m-d'), 'to' => $bill['to']->format('Y-m-d')];
                            $name = 'the bill of ' . $bill['date']->format('d M Y');
                        @endphp
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('banks.show', [$account] + $dates) }}" class="cell-title">{{ $bill['date']->format('d M Y') }}</a></td>
                            <td class="text-nowrap">{{ $bill['from']->format('d M') }} to {{ $bill['to']->format('d M Y') }}</td>
                            <td class="text-nowrap"><span class="chip chip--{{ $colour }}">{{ $status }}</span></td>
                            <td class="num money">{{ Money::inr($bill['spent']) }}</td>
                            <td class="num"><strong class="money">{{ Money::inr($bill['amount']) }}</strong> @if ($bill['before'] > 0) <span class="cell-sub text-nowrap">{{ Money::inr($bill['before']) }} from before</span> @endif</td>
                            <td class="num money">{{ Money::inr($bill['paid']) }}</td>
                            <td class="num money">{{ $bill['latest'] || $bill['left'] <= 0 ? Money::inr($bill['left']) : '—' }}</td>
                            <td class="actions">
                                <a href="{{ route('banks.show', [$account] + $dates) }}" class="icon-btn-sm" title="View what is on it" aria-label="View {{ $name }}"><i class="ri-eye-line"></i></a>
                                <a href="{{ route('banks.statement', [$account, 'print' => 1] + $dates) }}" class="icon-btn-sm" title="Print" aria-label="Print {{ $name }}"><i class="ri-printer-line"></i></a>
                                <a href="{{ route('banks.statement', [$account, 'download' => 'pdf'] + $dates) }}" class="icon-btn-sm" title="Download PDF" aria-label="Download {{ $name }} as PDF"><i class="ri-download-2-line"></i></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="table-foot">A payment to the card pays the newest bill first. Anything left unpaid is added to the next bill.</p>
    @endif
</section>
