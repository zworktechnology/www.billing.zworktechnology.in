@use('App\Support\Money')
@use('App\Support\GstReturn')
@php
    $names = ['taxable' => ['3.1 (a)', 'Sales with GST'], 'zero' => ['3.1 (b)', 'Exports and SEZ sales'], 'nil' => ['3.1 (c)', 'Sales at 0%']];
    $rows = [];
    foreach ($return->supplies() as $box => $s) $rows[] = [$names[$box][0], $names[$box][1], $s];
    foreach ($return->otherStates() as $state => $s) $rows[] = ['3.2', 'Of these, to ' . $state . ' without GSTIN', $s];
    $rows[] = ['4 (A)(5)', 'Credit from purchases', $return->credit()];
    $steps = ['due' => 'GST on sales, in full rupees', 'used' => 'Paid with credit', 'cash' => 'To pay in cash', 'left' => 'Credit left over'];
@endphp
<section class="panel">
    <div class="panel__head panel__head--ruled"><div><h2 class="panel__title">What to enter in GSTR-3B</h2><p class="panel__desc">{{ $period['label'] }}</p></div></div>
    <div class="table-responsive">
        <table class="data-table data-table--tight">
            <thead><tr><th scope="col">Table</th><th scope="col">What</th><th scope="col" class="num">Taxable value</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach</tr></thead>
            <tbody>
                @foreach ($rows as [$table, $what, $s])
                    <tr><td class="text-nowrap">{{ $table }}</td><td>{{ $what }}</td><td class="num money">{{ $orDash($s['taxable']) }}</td>@foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ $orDash($s[$head]) }}</td> @endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="panel__head panel__head--ruled"><div><h2 class="panel__title">Payment of tax</h2><p class="panel__desc">Table 6.1</p></div></div>
    <div class="table-responsive">
        <table class="data-table data-table--tight">
            <thead><tr><th scope="col">What</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach<th scope="col" class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($steps as $key => $label)
                    <tr><td>@if ($key === 'cash') <strong>{{ $label }}</strong> @else {{ $label }} @endif</td>@foreach (GstReturn::HEADS as $head => $n) <td class="num money">{{ $orDash($payment[$key][$head]) }}</td> @endforeach<td class="num"><strong class="money">{{ Money::inr(array_sum($payment[$key])) }}</strong></td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="table-foot">Credit left from earlier periods, reverse charge, interest and late fees are not included. The portal shows and adds them.</p>
</section>

<div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
    @include('reports.paper', [
        'heading' => 'GST to pay', 'under' => 'Figures for GSTR-3B', 'what' => 'report', 'size' => 'paper__names',
        'facts' => ['Period' => $period['label'], 'GST on sales' => Money::inr($return->output()['tax']), 'Credit' => Money::inr($return->credit()['tax']), 'To pay' => Money::inr($payment['total'])],
        'account' => ['GSTIN', $registration->gstin, [$registration->branches->pluck('name')->implode(', ')]],
        'columns' => ['What' => false, 'Taxable' => true, 'IGST' => true, 'CGST' => true, 'SGST' => true],
        'rows' => [...array_map(fn ($r) => [[$r[1], 'Table ' . $r[0]], $orDash($r[2]['taxable']), $orDash($r[2]['igst']), $orDash($r[2]['cgst']), $orDash($r[2]['sgst'])], $rows),
            ...array_map(fn ($key) => [$steps[$key], '', $orDash($payment[$key]['igst']), $orDash($payment[$key]['cgst']), $orDash($payment[$key]['sgst'])], array_keys($steps))],
        'foot' => null, 'empty' => '',
        'explain' => ['How to read this', 'Credit left from earlier periods, reverse charge, interest and late fees are not included.'],
        'sums' => ['GST on sales' => Money::inr($return->output()['tax']), 'To pay in cash' => Money::inr($payment['total'])],
    ])
</div>
