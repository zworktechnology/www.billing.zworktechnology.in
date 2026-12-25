{{-- The printed A4 page. Everything comes from the copies kept on the invoice; payments never change it. --}}
@php
    $rs = fn ($n) => \App\Support\Money::inr($n);
    [$seller, $buyer, $pay] = [$document->seller, $document->buyer, $document->payment ?? []];
    $tax = $document->with_tax;
    $bill = $document instanceof \App\Models\Invoice;
    $day = fn ($date) => $date->format('d M Y');
    $signature = app(\App\Services\Signatures::class)->dataUri($seller['signature'] ?? null);
    $qr = $document->upiQr();
    $bank = array_filter(['Account name' => $pay['holder'] ?? null, 'Account number' => $pay['account_number'] ?? null, 'IFSC' => $pay['ifsc'] ?? null, 'Bank' => implode(', ', array_filter([$pay['bank_name'] ?? null, $pay['bank_branch'] ?? null]))]);
    $upi = array_filter(['UPI ID' => $pay['upi_id'] ?? null, 'UPI number' => $pay['upi_number'] ?? null]);
    $facts = array_filter([
        $bill ? 'Invoice number' : 'Proforma number' => $document->number,
        'Date' => $day($document->invoice_date),
        $document::DEADLINE[1] => $document->deadline() ? $day($document->deadline()) : null,
        'Reference' => $bill ? $document->proforma?->number : null,
    ]);
    // With one rate for every line the headings name it ("GST 18%", "CGST 9%"); otherwise each line does.
    $rates = $document->items->pluck('tax_rate')->map(fn ($r) => (float) $r)->unique();
    $oneRate = $rates->count() === 1;
    $rate = $oneRate ? ' ' . ($document->interstate ? $rates->first() : $rates->first() / 2) . '%' : '';
@endphp
<article class="paper" aria-label="{{ $document::LABEL }} {{ $document->number }}">
    @include('billing.paper-head', ['heading' => ucwords($document::LABEL)])

    @if ($document->cancelled_at) <div class="paper__cancelled" aria-hidden="true">Cancelled</div> @endif

    <dl class="paper__facts">
        @foreach ($facts as $label => $value) <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div> @endforeach
        <div class="paper__due"><dt>{{ $bill ? 'Total amount' : 'Estimated total' }}</dt><dd>{{ $rs($document->net) }}</dd></div>
    </dl>

    <div class="paper__parties">
        <div>
            <h3>From</h3>
            <p class="paper__name">M/s. {{ $seller['name'] }}</p>
            <p>{{ $seller['address'] }}</p>
            @if ($seller['gstin']) <p>GSTIN: {{ $seller['gstin'] }}</p> @endif
        </div>
        <div>
            <h3>Bill to</h3>
            <p class="paper__name">{{ $buyer['name'] }}</p>
            <p>{{ $buyer['address'] }}</p>
            @if ($tax && $buyer['gstin']) <p>GSTIN: {{ $buyer['gstin'] }}</p> @endif
            @if ($bill && $tax && ! empty($buyer['supply'])) <p>Place of supply: {{ $buyer['supply'] }}</p> @endif
        </div>
    </div>

    {{-- "rate" is the cost of one unit; the Rate column is quantity x unit cost. Without GST that is the amount itself. --}}
    <table @class(['paper__items', 'paper__items--gst' => $tax])>
        <thead>
            <tr>
                <th>#</th>
                <th class="is-text">Description</th>
                @if ($tax) <th>HSN/SAC</th> @endif
                <th class="is-num">Qty</th>
                <th class="is-num">Unit cost</th>
                @if ($tax) <th class="is-num">Rate</th> @endif
                @if ($tax) <th class="is-num">GST{{ $oneRate ? ' ' . $rates->first() . '%' : '' }}</th> @endif
                <th class="is-num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($document->items as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="is-text">{{ $item->description }}</td>
                    @if ($tax) <td>{{ $item->hsn }}</td> @endif
                    <td class="is-num">{{ $item->quantityLabel() }}</td>
                    <td class="is-num">{{ $rs($item->rate) }}</td>
                    @if ($tax) <td class="is-num">{{ $rs($item->amount) }}</td> @endif
                    @if ($tax) <td class="is-num">{{ $rs($item->tax) }}@unless ($oneRate)<small>{{ (float) $item->tax_rate }}%</small>@endunless</td> @endif
                    <td class="is-num">{{ $rs($tax ? $item->total() : $item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="paper__sum">
        <div>
            <h3>Amount in words</h3>
            <p>{{ $document->netInWords() }}</p>
        </div>
        <dl>
            <div><dt>{{ $tax ? 'Subtotal without GST' : 'Subtotal' }}</dt><dd>{{ $rs($document->amount) }}</dd></div>
            @foreach ($document->taxes() as $name => $value) <div><dt>{{ $name }}{{ $rate }}</dt><dd>{{ $rs($value) }}</dd></div> @endforeach
            @if ((float) $document->discount) <div><dt>Discount</dt><dd>-{{ $rs($document->discount) }}</dd></div> @endif
            @if ((float) $document->round_off) <div><dt>Round off</dt><dd>{{ $rs($document->round_off) }}</dd></div> @endif
            <div class="paper__net"><dt>Total</dt><dd>{{ $rs($document->net) }}</dd></div>
        </dl>
    </div>

    @if ($bank || $upi)
        <div class="paper__pay">
            @if ($bank)
                <div>
                    <h3>Bank transfer</h3>
                    <dl>@foreach ($bank as $label => $value) <dt>{{ $label }}</dt><dd>{{ $value }}</dd> @endforeach</dl>
                </div>
            @endif
            @if ($upi)
                <div class="paper__upi">
                    <h3>Pay by UPI</h3>
                    <dl>@foreach ($upi as $label => $value) <dt>{{ $label }}</dt><dd>{{ $value }}</dd> @endforeach</dl>
                </div>
            @endif
            @if ($qr) <div class="paper__qr"><div role="img" aria-label="UPI QR code">{!! $qr !!}</div><span>Scan to pay</span></div> @endif
        </div>
    @endif

    <div @class(['paper__end', 'is-signed' => $signature])>
        <div>
            @if ($document->message)
                <h3>Acknowledgment</h3>
                <p>{!! nl2br(e($document->message)) !!}</p>
            @endif
        </div>
        @include('billing.paper-sign')
    </div>

    @include('billing.paper-foot', ['what' => 'invoice'])
</article>
