{{-- A page of expenses. Takes $expenses. --}}
@use('App\Support\Money')
@php
    $mayEdit = auth()->user()->can('expenses.update');
    $mayDelete = auth()->user()->can('expenses.delete');
@endphp
<div class="table-responsive">
    <table class="data-table data-table--tight">
        <thead>
            <tr>
                <th scope="col">Date</th>
                <th scope="col">Type</th>
                <th scope="col">For</th>
                <th scope="col">Paid to</th>
                <th scope="col">Paid from</th>
                <th scope="col">Branch</th>
                <th scope="col" class="num">Amount</th>
                <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($expenses as $expense)
                @php $name = $expense->subject() ?? $expense->description ?? $expense->typeLabel(); @endphp
                <tr>
                    <td class="text-nowrap">{{ $expense->expense_date->format('d M Y') }}</td>
                    <td class="text-nowrap">{{ $expense->typeLabel() }}</td>
                    <td>
                        <a href="{{ route('expenses.show', $expense) }}" class="cell-title">{{ $name }}</a>
                        @if ($expense->file) <a href="{{ route('expenses.file', $expense) }}" target="_blank" rel="noopener" title="Open the bill" aria-label="Open the bill of {{ $name }}"><i class="ri-attachment-2"></i></a> @endif
                        @if ($expense->description && $expense->description !== $name) <span class="cell-sub text-break">{{ $expense->description }}</span> @endif
                    </td>
                    <td class="text-break">{{ $expense->payee() ?? '—' }} @if ($expense->paid_to && $expense->vendor) <span class="cell-sub">{{ $expense->vendor->displayName() }}</span> @endif</td>
                    <td>
                        <span>{{ $expense->account->name }}</span>
                        @if ($how = implode(' · ', array_filter([! $expense->account->isCash() && ! $expense->account->isCard() ? (\App\Models\BankEntry::METHODS[$expense->method] ?? null) : null, $expense->reference]))) <span class="cell-sub text-break">{{ $how }}</span> @endif
                    </td>
                    <td><span class="code-tag text-nowrap" title="{{ $expense->branch->name }}">{{ $expense->branch->code }}</span></td>
                    <td class="num"><strong class="money">{{ Money::inr($expense->amount) }}</strong></td>
                        <td class="actions">
                            <a href="{{ route('expenses.show', $expense) }}" class="icon-btn-sm" title="View" aria-label="View {{ $name }}"><i class="ri-eye-line"></i></a>
                            <a href="{{ route('expenses.show', [$expense, 'print' => 1]) }}" class="icon-btn-sm" title="Print" aria-label="Print {{ $name }}"><i class="ri-printer-line"></i></a>
                            <a href="{{ route('expenses.show', [$expense, 'download' => 'pdf']) }}" class="icon-btn-sm" title="Download PDF" aria-label="Download {{ $name }} as PDF"><i class="ri-download-2-line"></i></a>
                            @if ($mayEdit) <a href="{{ route('expenses.edit', $expense) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $name }}"><i class="ri-pencil-line"></i></a> @endif
                            @if ($mayDelete)
                                <form method="POST" action="{{ route('expenses.destroy', $expense) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $name }}"
                                        data-confirm="Delete this expense?" data-confirm-note="{{ Money::inr($expense->amount) }} goes back into {{ $expense->account->name }}. This can't be undone." data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i></button>
                                </form>
                            @endif
                        </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="table-foot">
    <span>Showing {{ $expenses->firstItem() }}–{{ $expenses->lastItem() }} of {{ $expenses->total() }}</span>
    {{ $expenses->links('pagination::simple-bootstrap-5') }}
</div>
