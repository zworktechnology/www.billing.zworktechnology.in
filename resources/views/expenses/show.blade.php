@extends('layouts.app')

@use('App\Models\BankEntry')
@use('App\Support\Money')

@php
    $name = $expense->subject() ?? $expense->description ?? $expense->typeLabel();
    $fileName = 'Expense ' . $expense->expense_date->format('d-m-Y') . ' ' . Str::limit($name, 60, '');
    $method = BankEntry::METHODS[$expense->method] ?? null;
    $facts = array_filter([
        'Amount' => Money::inr($expense->amount),
        'GST in it' => (float) $expense->gst_amount ? Money::inr($expense->gst_amount) : null,
        "Supplier's GSTIN" => $expense->supplier_gstin,
        'Date' => $expense->expense_date->format('d M Y'),
        'Type' => $expense->typeLabel(),
        'Category' => $expense->category?->name,
        'Client' => $expense->party?->displayName(),
        'Salary for' => $expense->salary_month?->format('F Y'),
        $expense->type === 'salary' ? 'Employee' : 'Paid to' => $expense->paid_to,
        'Vendor' => $expense->vendor?->displayName(),
        'Paid by' => $method,
        'Bill or reference' => $expense->reference,
        'Card bill' => $expense->account->isCard() ? \App\Support\CardBills::dateFor($expense->account, $expense->expense_date)->format('d M Y') : null,
        'Branch' => $expense->branch->name,
        'Recorded by' => $expense->creator?->name,
    ]);
@endphp

@section('title', $name)
@section('subtitle', $expense->typeLabel() . ' expense, ' . $expense->expense_date->format('d M Y') . '.')

@include('billing.paper-assets')

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        @can('expenses.update') <a href="{{ route('expenses.edit', $expense) }}" class="btn btn-outline"><i class="ri-pencil-line"></i> Edit</a> @endcan
        @include('reports.actions')
    </div>
@endsection

@section('content')
    <div class="inv-view">
        <div class="paper-frame" data-paper-frame>@include('expenses.paper')</div>

        <aside class="inv-side">
            <section class="panel">
                <div class="panel__head"><h2 class="panel__title">Summary</h2></div>
                <dl class="fy-facts">
                    <div><dt>Paid from</dt><dd>@can('banks.view') <a href="{{ route('banks.show', $expense->account) }}">{{ $expense->account->name }}</a> @else {{ $expense->account->name }} @endcan</dd></div>
                    @foreach ($facts as $label => $value) <div><dt>{{ $label }}</dt><dd class="text-break">{{ $value }}</dd></div> @endforeach
                </dl>
            </section>

            @if ($hasFile)
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Uploaded bill</h2></div>
                    <a href="{{ route('expenses.file', $expense) }}" target="_blank" rel="noopener" class="bill-photo">
                        @if (Str::endsWith($expense->file, '.pdf')) <i class="ri-file-pdf-2-line" aria-hidden="true"></i> {{ $expense->file_name }}
                        @else <img src="{{ route('expenses.file', $expense) }}" alt="Open {{ $expense->file_name }}"> @endif
                    </a>
                </section>
            @endif

            @if ($expense->notes)
                <section class="panel">
                    <div class="panel__head"><h2 class="panel__title">Private notes</h2></div>
                    <p class="party-notes">{{ $expense->notes }}</p>
                </section>
            @endif

            @can('expenses.delete')
                <form method="POST" action="{{ route('expenses.destroy', $expense) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger-soft w-100" data-confirm="Delete this expense?" data-confirm-note="{{ Money::inr($expense->amount) }} goes back into {{ $expense->account->name }}. This can't be undone." data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i> Delete this expense</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
