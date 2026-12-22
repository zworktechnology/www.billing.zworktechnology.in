@use('App\Support\Money')
@use('App\Support\GstReturn')
@php($sum = $return->output())
<section class="panel">
    <div class="panel__head panel__head--ruled">
        <div><h2 class="panel__title">Sales by GSTR-1 table</h2><p class="panel__desc">The CSV files use the column names of the GST portal's offline tool.</p></div>
    </div>
    <div class="table-responsive">
        <table class="data-table data-table--tight">
            <thead><tr><th scope="col">Table</th><th scope="col">Sales to</th><th scope="col" class="num">Invoices</th><th scope="col" class="num">Taxable value</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach<th scope="col" class="actions"><span class="visually-hidden">Download</span></th></tr></thead>
            <tbody>
                @foreach ($return->sections() as $key => $row)
                    @continue (! $row['invoices'] && ! in_array($key, ['b2b', 'b2cs'], true))
                    <tr>
                        <td>{{ GstReturn::SECTIONS[$key][0] }}</td>
                        <td>{{ GstReturn::SECTIONS[$key][1] }}</td>
                        <td class="num">{{ $row['invoices'] ?: '—' }}</td>
                        <td class="num money">{{ $orDash($row['taxable']) }}</td>
                        @foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ $orDash($row[$head]) }}</td> @endforeach
                        <td class="actions">@if ($row['invoices']) <a href="{{ $csv($key === 'sez' ? 'b2b' : $key) }}" class="btn btn-outline btn-sm" aria-label="Download {{ GstReturn::SECTIONS[$key][1] }} as CSV"><i class="ri-download-2-line"></i> CSV</a> @endif</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="2">Total</th><td class="num">{{ $return->sales()->count() }}</td><td class="num money">{{ Money::inr($sum['taxable']) }}</td>@foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ Money::inr($sum[$head]) }}</td> @endforeach<td></td></tr></tfoot>
        </table>
    </div>
</section>

@if ($return->sales()->isNotEmpty())
    <section class="panel">
        <div class="panel__head panel__head--ruled">
            <div><h2 class="panel__title">HSN and SAC summary</h2><p class="panel__desc">Table 12</p></div>
            <div class="d-flex flex-wrap gap-2">
                @foreach (['B2B' => 'hsn-b2b', 'B2C' => 'hsn-b2c'] as $type => $sheet)
                    @if ($return->hsn()->contains('type', $type)) <a href="{{ $csv($sheet) }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> {{ $type }} CSV</a> @endif
                @endforeach
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead><tr><th scope="col">Code</th><th scope="col">Sales to</th><th scope="col" class="num">Rate</th><th scope="col" class="num">Taxable value</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach<th scope="col" class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($return->hsn() as $h)
                        <tr>
                            <td><strong>{{ $h['hsn'] ?? 'No code' }}</strong></td>
                            <td>{{ $h['type'] === 'B2B' ? 'With GSTIN' : 'Without GSTIN' }}</td>
                            <td class="num">{{ $h['rate'] }}%</td>
                            <td class="num money">{{ Money::inr($h['taxable']) }}</td>
                            @foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ $orDash($h[$head]) }}</td> @endforeach
                            <td class="num money">{{ Money::inr($h['taxable'] + $h['tax']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel__head panel__head--ruled">
            <div><h2 class="panel__title">Tax invoices</h2><p class="panel__desc">Cancelled invoices are left out.</p></div>
            <a href="{{ $csv('sales') }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> CSV</a>
        </div>
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead><tr><th scope="col">Invoice</th><th scope="col">Customer</th><th scope="col">Place of supply</th><th scope="col">Table</th><th scope="col" class="num">Taxable value</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach<th scope="col" class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($return->sales() as $row)
                        <tr>
                            <td class="text-nowrap">@can('tax-invoices.view') <a href="{{ route('tax-invoices.show', $row['invoice']) }}" class="cell-title">{{ $row['invoice']->number }}</a> @else <span class="cell-title">{{ $row['invoice']->number }}</span> @endcan <span class="cell-sub">{{ $row['invoice']->invoice_date->format('d M Y') }}</span></td>
                            <td>{{ $row['name'] }} <span class="cell-sub">{{ $row['gstin'] ?? 'No GSTIN' }}</span></td>
                            <td>{{ $row['place'] ?? 'Not known' }}</td>
                            <td>{{ GstReturn::SECTIONS[$row['section']][0] }}</td>
                            <td class="num money">{{ Money::inr($row['taxable']) }}</td>
                            @foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ $orDash($row[$head]) }}</td> @endforeach
                            <td class="num"><strong class="money">{{ Money::inr($row['invoice']->net) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if ($documents = $return->documents())
    <section class="panel">
        <div class="panel__head panel__head--ruled">
            <div><h2 class="panel__title">Documents issued</h2><p class="panel__desc">Table 13</p></div>
            <a href="{{ $csv('documents') }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> CSV</a>
        </div>
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead><tr><th scope="col">From</th><th scope="col">To</th><th scope="col" class="num">Total</th><th scope="col" class="num">Cancelled</th><th scope="col" class="num">Issued</th></tr></thead>
                <tbody>
                    @foreach ($documents as $d) <tr><td>{{ $d['from'] }}</td><td>{{ $d['to'] }}</td><td class="num">{{ $d['total'] }}</td><td class="num">{{ $d['cancelled'] ?: '—' }}</td><td class="num">{{ $d['total'] - $d['cancelled'] }}</td></tr> @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

<div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
    @include('reports.paper', [
        'heading' => 'GST sales', 'under' => 'Tax invoices for GSTR-1', 'what' => 'report', 'size' => 'paper__names',
        'facts' => ['Period' => $period['label'], 'Invoices' => $return->sales()->count(), 'Taxable value' => Money::inr($sum['taxable']), 'GST' => Money::inr($sum['tax'])],
        'account' => ['GSTIN', $registration->gstin, [$registration->branches->pluck('name')->implode(', ')]],
        'columns' => ['Invoice' => false, 'Customer' => false, 'Taxable' => true, 'IGST' => true, 'CGST' => true, 'SGST' => true, 'Total' => true],
        'rows' => $return->sales()->map(fn ($r) => [[$r['invoice']->number, $r['invoice']->invoice_date->format('d M Y')], [$r['name'], $r['gstin'] ?? 'No GSTIN'], Money::inr($r['taxable']), $orDash($r['igst']), $orDash($r['cgst']), $orDash($r['sgst']), Money::inr($r['invoice']->net)])->all(),
        'foot' => ['Total', '', Money::inr($sum['taxable']), Money::inr($sum['igst']), Money::inr($sum['cgst']), Money::inr($sum['sgst']), Money::inr($return->sales()->sum(fn ($r) => (float) $r['invoice']->net))],
        'empty' => 'No tax invoices in this period.',
        'explain' => ['How to read this', 'Cancelled invoices are left out. The total is after discount and rounding.'],
        'sums' => ['Taxable value' => Money::inr($sum['taxable']), 'GST' => Money::inr($sum['tax'])],
    ])
</div>
