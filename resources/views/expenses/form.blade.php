@extends('layouts.app')

@php
    use App\Models\Expense;
    use App\Support\Money;
    $party = $expense; // the shared field partial reads its values from $party
    $about = Expense::TYPES[$type];
    $account = old('account', $accounts->firstWhere('id', $expense->bank_account_id ?? $usual)?->uid ?? $accounts->first()?->uid);
    $salary = $type === 'salary';
    $note = $type === 'credit_card' ? 'notes' : 'description';
    [$maxKb, $maxLabel] = [\App\Services\ExpenseFiles::maxKb(), \App\Services\ExpenseFiles::maxLabel()];
@endphp

@section('title', $expense->exists ? 'Edit expense' : 'New expense')
@section('subtitle', $expense->exists ? $about['label'] . ', ' . $branch->name : 'For ' . $branch->name . '.')

@push('scripts')
    <script src="{{ asset('assets/js/expense.js') }}?v=4" defer></script>
@endpush

@section('content')
    @if ($accounts->isNotEmpty() || ! $expense->exists)
        <nav class="exp-pick" aria-label="Type of expense">
            @foreach (Expense::TYPES as $key => $t)
                <a href="{{ $expense->exists ? route('expenses.edit', [$expense, 'type' => $key]) : route('expenses.create', ['type' => $key]) }}" class="{{ $type === $key ? 'is-active' : '' }}" @if ($type === $key) aria-current="page" @endif>
                    <i class="{{ $t['icon'] }}" aria-hidden="true"></i>
                    <span><strong>{{ $t['label'] }}</strong><small>{{ $t['hint'] }}</small></span>
                </a>
            @endforeach
        </nav>
        @if ($expense->exists && $expense->isDirty('type')) <p class="exp-about mb-3">The type changes from {{ Expense::TYPES[$expense->getOriginal('type')]['label'] }} to {{ $about['label'] }} when you save.</p> @endif
    @endif

    @if ($accounts->isEmpty())
        <section class="panel">
            <div class="empty empty--lg">
                <i class="{{ $about['icon'] }}" aria-hidden="true"></i>
                <strong>No account yet</strong>
                <span>Add the bank account, card or cash you pay from first.</span>
                @can('banks.create') <a href="{{ route('banks.create') }}" class="btn btn-primary mt-3"><i class="ri-add-line"></i> Add account</a> @endcan
            </div>
        </section>
    @else
    <form method="POST" action="{{ $expense->exists ? route('expenses.update', $expense) : route('expenses.store') }}" data-submit-once data-expense-form class="party-form" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($expense->exists) @method('PUT') @else
            <input type="hidden" name="branch" value="{{ $branch->uid }}">
        @endif
        <input type="hidden" name="type" value="{{ $type }}">

        @if ($errors->any()) <div class="alert alert-danger">Nothing was saved yet. Please fix the fields marked in red. If you chose a file, choose it again.</div> @endif

        <section class="fsec" aria-labelledby="sec-expense">
            <div class="fsec__intro">
                <h2 id="sec-expense">{{ $about['label'] }}</h2>
                <p>{{ $about['about'] }}</p>
            </div>
            <div class="panel fields">
                @include('parties.field', ['name' => 'amount', 'label' => 'Amount', 'required' => true, 'prefix' => '₹', 'attrs' => 'maxlength="20" inputmode="decimal"'])
                @include('parties.field', ['name' => 'expense_date', 'label' => 'Date', 'type' => 'date', 'required' => true, 'value' => $expense->expense_date->format('Y-m-d'), 'attrs' => 'max="' . today()->format('Y-m-d') . '"'])
                @if ($type === 'client')
                    <div class="f-2">
                        <label for="customer" class="form-label">Client <span class="text-danger">*</span></label>
                        <select id="customer" name="customer" data-placeholder="Choose a client" data-search-hint="Name, code or mobile" data-empty="No client found" class="form-select @error('customer') is-invalid @enderror">
                            <option value="">Choose a client</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->uid }}" data-note="{{ implode(' · ', array_filter([$c->code(), $c->city])) }}" data-search="{{ $c->name }} {{ $c->mobile }}" @selected(old('customer', $expense->party?->uid) === $c->uid)>{{ $c->displayName() }}</option>
                            @endforeach
                        </select>
                        @error('customer') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
                @if ($categories)
                    <div class="f-2">
                        <div class="label-row">
                            <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                            @can('expenses.update') <a href="{{ route('expense-categories.index') }}">Manage</a> @endcan
                        </div>
                        <select id="category" name="category" data-placeholder="Choose a category" class="form-select @error('category') is-invalid @enderror">
                            <option value="">Choose a category</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->uid }}" @selected(old('category', $expense->category?->uid) === $c->uid)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                        @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
                @if ($salary)
                    @include('parties.field', ['name' => 'paid_to', 'label' => 'Employee', 'required' => true, 'attrs' => 'maxlength="160" list="names"'])
                    <div class="f-2">
                        <label for="salary_month" class="form-label">Salary for <span class="text-danger">*</span></label>
                        <select id="salary_month" name="salary_month" class="form-select @error('salary_month') is-invalid @enderror">
                            @foreach ($months as $key => $label) <option value="{{ $key }}" @selected(old('salary_month', $expense->salary_month?->format('Y-m')) === $key)>{{ $label }}</option> @endforeach
                        </select>
                        @error('salary_month') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @elseif ($type === 'credit_card')
                    @include('parties.field', ['name' => 'description', 'label' => 'What for', 'required' => true, 'size' => 'f-1', 'attrs' => 'maxlength="255" placeholder="e.g. Figma subscription"'])
                @else
                    @include('parties.field', ['name' => 'paid_to', 'label' => 'Paid to', 'attrs' => 'maxlength="160" list="names" placeholder="Shop, company or person"'])
                @endif
                @if ($type === 'client')
                    <div class="f-2">
                        <label for="vendor" class="form-label">Vendor</label>
                        <select id="vendor" name="vendor" data-placeholder="No vendor" data-search-hint="Name, code or mobile" data-empty="No vendor found" class="form-select @error('vendor') is-invalid @enderror">
                            <option value="">No vendor</option>
                            @foreach ($vendors as $v)
                                <option value="{{ $v->uid }}" data-note="{{ implode(' · ', array_filter([$v->code(), $v->city])) }}" data-search="{{ $v->name }} {{ $v->mobile }}" @selected(old('vendor', $expense->vendor?->uid) === $v->uid)>{{ $v->displayName() }}</option>
                            @endforeach
                        </select>
                        @error('vendor') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
                <datalist id="names">@foreach ($names as $name) <option value="{{ $name }}"> @endforeach</datalist>
            </div>
        </section>

        <section class="fsec" aria-labelledby="sec-payment">
            <div class="fsec__intro">
                <h2 id="sec-payment">Payment and bill</h2>
                <p>Choose any bank account, card or cash. The money is taken out of it when you save.</p>
            </div>
            <div class="panel fields">
                <div class="f-2">
                    <label for="account" class="form-label">Paid from <span class="text-danger">*</span></label>
                    <select id="account" name="account" class="form-select @error('account') is-invalid @enderror">
                        @foreach ($accounts as $a)
                            <option value="{{ $a->uid }}" data-note="{{ $a->isCard() && $a->balance() < 0 ? Money::inr(-$a->balance()) . ' to pay on it' : Money::inr($a->balance()) . ' in it' }}" @if ($a->isCard()) data-bill-day="{{ $a->billDay() }}" @endif @selected($account === $a->uid)>{{ $a->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text" data-account-note></div>
                    @error('account') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @include('parties.field', ['name' => 'reference', 'label' => 'Bill or reference number', 'attrs' => 'maxlength="80"'])
                @if ($gst)
                    @include('parties.field', ['name' => 'gst_amount', 'label' => 'GST in the amount', 'prefix' => '₹', 'help' => 'Leave empty if the bill has no GST you can claim.', 'attrs' => 'maxlength="20" inputmode="decimal"'])
                    @include('parties.field', ['name' => 'supplier_gstin', 'label' => "Supplier's GSTIN", 'upper' => true, 'attrs' => 'maxlength="18" list="gstins"'])
                    <datalist id="gstins">@foreach ($gstins as $gstin => $name) <option value="{{ $gstin }}">{{ $name }}</option> @endforeach</datalist>
                @endif
                <div class="f-1">
                    <label for="{{ $note }}" class="form-label">Note</label>
                    <textarea id="{{ $note }}" name="{{ $note }}" rows="2" maxlength="1000" class="form-control @error($note) is-invalid @enderror">{{ old($note, $expense->{$note}) }}</textarea>
                    @error($note) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @if ($note !== 'notes' && $expense->notes) <div class="form-text">Earlier private note: {{ $expense->notes }}</div> @endif
                </div>
                <div class="f-1">
                    <label for="file" class="form-label">{{ $expense->file ? 'Replace the file' : 'Upload the bill' }}</label>
                    @if ($expense->file)
                        <div class="file-now">
                            <a href="{{ route('expenses.file', $expense) }}" target="_blank" rel="noopener"><i class="ri-attachment-2" aria-hidden="true"></i> {{ $expense->file_name }}</a>
                            <label class="form-check m-0"><input type="checkbox" class="form-check-input" name="remove_file" value="1"> <span class="form-check-label">Remove</span></label>
                        </div>
                    @endif
                    <input type="file" id="file" name="file" accept="application/pdf,image/jpeg,image/png,image/webp" data-max="{{ $maxKb * 1024 }}" class="form-control @error('file') is-invalid @enderror">
                    @error('file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text" data-file-note data-too-big="This file is too large. It must be smaller than {{ $maxLabel }}.">PDF, JPG, PNG or WebP, up to {{ $maxLabel }}. Large photos are made smaller for you.</div>
                </div>
            </div>
        </section>

        <div class="form-bar panel__foot">
            <span>Fields marked <span class="text-danger">*</span> are required.</span>
            <div class="d-flex gap-2">
                <a href="{{ route('expenses.index') }}" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $expense->exists ? 'Save changes' : 'Save expense' }}</button>
            </div>
        </div>
    </form>
    @endif
@endsection
