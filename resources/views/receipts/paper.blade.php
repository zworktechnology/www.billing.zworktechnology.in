{{-- The printed A4 receipt. Names and addresses come from the copies kept on it. --}}
@php
    $rs = fn ($n) => \App\Support\Money::inr($n);
    [$seller, $buyer] = [$receipt->seller, $receipt->buyer];
    $signature = app(\App\Services\Signatures::class)->dataUri($seller['signature'] ?? null);
    $parts = $receipt->allocations;
    $gst = $parts->contains(fn ($part) => $part->invoice?->with_tax);
    $facts = array_filter([
        'Receipt number' => $receipt->number,
        'Date' => $receipt->receipt_date->format('d M Y'),
        'Paid by' => $receipt->methodLabel(),
        'Reference' => $receipt->reference,
    ]);
@endphp
<article class="paper" aria-label="Payment receipt {{ $receipt->number }}">
    @include('billing.paper-head', ['heading' => 'Payment Receipt'])

    @if ($receipt->cancelled_at) <div class="paper__cancelled" aria-hidden="true">Cancelled</div> @endif

    <dl class="paper__facts paper__facts--wrap">
        @foreach ($facts as $label => $value) <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach
        <div class="paper__due"><dt>Amount received</dt><dd>{{ $rs($receipt->amount) }}</dd></div>
    </dl>

    <div class="paper__parties">
        <div>
            <h3>Received by</h3>
            <p class="paper__name">M/s. {{ $seller['name'] }}</p>
            <p>{{ $seller['address'] }}</p>
            @if ($gst && $seller['gstin']) <p>GSTIN: {{ $seller['gstin'] }}</p> @endif
        </div>
        <div>
            <h3>Received from</h3>
            <p class="paper__name">{{ $buyer['name'] }}</p>
            <p>{{ $buyer['address'] }}</p>
            @if ($gst && $buyer['gstin']) <p>GSTIN: {{ $buyer['gstin'] }}</p> @endif
        </div>
    </div>

    <table class="paper__items">
        <thead>
            <tr>
                <th>#</th>
                <th class="is-text">Paid for</th>
                <th>Invoice date</th>
                <th class="is-num">Invoice total</th>
                <th class="is-num">Balance left</th>
                <th class="is-num">This payment</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($parts as $part)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="is-text">{{ $part->label() }}</td>
                    <td>{{ ($part->invoice?->invoice_date ?? $receipt->party->old_balance_date)?->format('d M Y') ?? '—' }}</td>
                    <td class="is-num">{{ ($sum = $part->invoice?->net ?? $receipt->party->old_balance) !== null ? $rs($sum) : '—' }}</td>
                    <td class="is-num">{{ $rs($part->balance) }}</td>
                    <td class="is-num">{{ $rs($part->amount) }}</td>
                </tr>
            @endforeach
            @if (($advance = round((float) $receipt->amount - (float) $parts->sum('amount'), 2)) > 0)
                <tr>
                    <td>{{ $parts->count() + 1 }}</td>
                    <td class="is-text" colspan="4">Advance for future invoices</td>
                    <td class="is-num">{{ $rs($advance) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="paper__sum">
        <div>
            <h3>Amount in words</h3>
            <p>{{ $receipt->amountInWords() }}</p>
        </div>
        <dl><div class="paper__net"><dt>Total received</dt><dd>{{ $rs($receipt->amount) }}</dd></div></dl>
    </div>

    <div @class(['paper__end', 'is-signed' => $signature])>
        <div>
            <h3>Acknowledgment</h3>
            <p>Thank you for your payment.{{ in_array($receipt->method, ['cheque'], true) ? ' This receipt is valid once the cheque has cleared.' : '' }}</p>
        </div>
        @include('billing.paper-sign')
    </div>

    @include('billing.paper-foot', ['what' => 'receipt'])
</article>
