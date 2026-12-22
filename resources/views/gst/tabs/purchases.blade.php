@use('App\Support\Money')
@use('App\Support\GstReturn')
@php($sum = $return->credit())
<section class="panel">
    <div class="panel__head panel__head--ruled">
        <div>
            <h2 class="panel__title">Expenses with GST</h2>
            <p class="panel__desc">Only claim what is also in GSTR-2B on the portal. Food, personal use and some other costs give no credit.</p>
        </div>
        @if ($return->purchases()->isNotEmpty()) <a href="{{ $csv('purchases') }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> CSV</a> @endif
    </div>
    @if ($return->purchases()->isEmpty())
        <div class="empty empty--lg">
            <i class="ri-shopping-bag-3-line" aria-hidden="true"></i>
            <strong>No GST on purchases yet</strong>
            <span>Open an expense and fill in the GST and the supplier's GSTIN from its bill.</span>
        </div>
    @else
        <div class="table-responsive">
            <table class="data-table data-table--tight">
                <thead><tr><th scope="col">Date</th><th scope="col">Supplier</th><th scope="col">For</th><th scope="col">Bill</th><th scope="col" class="num">Taxable value</th>@foreach (GstReturn::HEADS as $label) <th scope="col" class="num">{{ $label }}</th> @endforeach<th scope="col" class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($return->purchases() as $row)
                        @php($e = $row['expense'])
                        <tr>
                            <td class="text-nowrap">{{ $e->expense_date->format('d M Y') }}</td>
                            <td>{{ $e->payee() ?? 'Name not entered' }} <span class="cell-sub">{{ $e->supplier_gstin }}</span></td>
                            <td>@can('expenses.view') <a href="{{ route('expenses.show', $e) }}" class="cell-title">{{ $e->subject() ?? $e->description ?? $e->typeLabel() }}</a> @else {{ $e->subject() ?? $e->typeLabel() }} @endcan</td>
                            <td>{{ $e->reference ?? '—' }}</td>
                            <td class="num money">{{ Money::inr($row['taxable']) }}</td>
                            @foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ $orDash($row[$head]) }}</td> @endforeach
                            <td class="num"><strong class="money">{{ Money::inr($e->amount) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row" colspan="4">Total</th><td class="num money">{{ Money::inr($sum['taxable']) }}</td>@foreach (GstReturn::HEADS as $head => $label) <td class="num money">{{ Money::inr($sum[$head]) }}</td> @endforeach<td class="num money">{{ Money::inr($sum['taxable'] + $sum['tax']) }}</td></tr></tfoot>
            </table>
        </div>
    @endif
    @if ($withoutGst)
        <p class="table-foot"><span>{{ $withoutGst }} other {{ Str::plural('expense', $withoutGst) }} in this period {{ $withoutGst === 1 ? 'has' : 'have' }} no GST filled in, salaries not counted. @can('expenses.view') <a href="{{ route('expenses.index', ['month' => $period['to']->min(today())->format('Y-m')]) }}">Open expenses</a> @endcan</span></p>
    @endif
</section>

<div class="paper-frame paper-frame--hidden" data-paper-frame aria-hidden="true">
    @include('reports.paper', [
        'heading' => 'GST purchases', 'under' => 'Expenses with GST', 'what' => 'report', 'size' => 'paper__ledger',
        'facts' => ['Period' => $period['label'], 'Expenses' => $return->purchases()->count(), 'Taxable value' => Money::inr($sum['taxable']), 'GST' => Money::inr($sum['tax'])],
        'account' => ['GSTIN', $registration->gstin, [$registration->branches->pluck('name')->implode(', ')]],
        'columns' => ['Date' => false, 'Supplier' => false, 'Taxable' => true, 'IGST' => true, 'CGST' => true, 'SGST' => true, 'Total' => true],
        'rows' => $return->purchases()->map(fn ($r) => [$r['expense']->expense_date->format('d M Y'), [$r['expense']->payee() ?? 'Name not entered', implode(' · ', array_filter([$r['expense']->supplier_gstin, $r['expense']->reference]))], Money::inr($r['taxable']), $orDash($r['igst']), $orDash($r['cgst']), $orDash($r['sgst']), Money::inr($r['expense']->amount)])->all(),
        'foot' => ['Total', '', Money::inr($sum['taxable']), Money::inr($sum['igst']), Money::inr($sum['cgst']), Money::inr($sum['sgst']), Money::inr($sum['taxable'] + $sum['tax'])],
        'empty' => 'No expenses with GST in this period.',
        'explain' => ['How to read this', 'Compare this with GSTR-2B on the GST portal before claiming the credit.'],
        'sums' => ['Taxable value' => Money::inr($sum['taxable']), 'GST' => Money::inr($sum['tax'])],
    ])
</div>
