@extends('layouts.app')

@section('title', 'Expenses')
@section('subtitle', $everywhere ? 'All branches.' : ($branch ? 'Spent in ' . $branch->name . '.' : 'Add a branch first.'))

@php
    use App\Models\Expense;
    use App\Support\Money;
    $keep = array_filter(['branch' => $everywhere ? 'all' : 'this', 'type' => $type, 'month' => $month === today()->format('Y-m') ? null : $month, 'category' => $category?->uid, 'q' => is_string(request('q')) ? request('q') : null]);
    $link = fn (array $change) => route('expenses.index', array_filter($change + $keep));
    $filtered = $type || $category || isset($keep['q']);
    $period = ($months + $bills)[$month];
@endphp

@section('actions')
    @if ($branch)
        <div class="d-flex gap-2">
            @include('reports.download', ['route' => 'expenses.report', 'keep' => \Illuminate\Support\Arr::except($keep, 'branch')])
            @can('expenses.update')
                <a href="{{ route('expense-categories.index') }}" class="btn btn-outline"><i class="ri-price-tag-3-line"></i> Categories</a>
            @endcan
            @can('expenses.create')
                <a href="{{ route('expenses.create', array_filter(['type' => $type])) }}" class="btn btn-primary"><i class="ri-add-line"></i> New expense</a>
            @endcan
        </div>
    @endif
@endsection

@section('content')
    <nav class="panel exp-types" aria-label="Filter by type">
        <a href="{{ $link(['type' => null]) }}" class="{{ $type ? '' : 'is-active' }}">
            <span>All expenses</span><strong class="money">{{ Money::inr((float) $sums->sum('total')) }}</strong><small>{{ $period }}</small>
        </a>
        @foreach (Expense::TYPES as $key => $about)
            <a href="{{ $link(['type' => $key, 'category' => $category?->type === $key ? $category->uid : null]) }}" class="{{ $type === $key ? 'is-active' : '' }}">
                <span><i class="{{ $about['icon'] }}" aria-hidden="true"></i> {{ $about['label'] }}</span><strong class="money">{{ Money::inr((float) $sums->get($key)?->total) }}</strong><small>{{ (int) $sums->get($key)?->number }} {{ Str::plural('expense', (int) $sums->get($key)?->number) }}</small>
            </a>
        @endforeach
    </nav>

    @if ($cards->isNotEmpty())
        <section class="panel" aria-label="Credit card bills">
            @foreach ($cards as $c)
                <div class="card-bills">
                    <div>
                        <a href="{{ route('banks.tab', [$c->card, 'bills']) }}" class="cell-title">{{ $c->card->name }}</a>
                        <span class="cell-sub">{{ $c->bills ? 'Bill of ' . $c->bills[0]['date']->format('d M Y') : 'No bill yet' }}, next one on {{ $c->next->format('d M Y') }}</span>
                    </div>
                    <span>Bill to pay <strong class="money">{{ Money::inr($c->due) }}</strong></span>
                    <span>Not billed yet <strong class="money">{{ Money::inr($c->unbilled) }}</strong></span>
                    <div>
                        <a href="{{ route('banks.tab', [$c->card, 'bills']) }}" class="btn btn-outline btn-sm">All bills</a>
                        @if ($c->owed > 0) @can('bank-entries.create') <a href="{{ route('bank-entries.create', ['type' => 'transfer', 'to' => $c->card->uid]) }}" class="btn btn-primary btn-sm">{{ $c->due > 0 ? 'Pay the bill' : 'Pay this card' }}</a> @endcan @endif
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    <section class="panel">
        <form method="GET" action="{{ route('expenses.index') }}" class="toolbar" role="search">
            @foreach (\Illuminate\Support\Arr::only($keep, ['branch', 'type']) as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $keep['q'] ?? '' }}" class="form-control" placeholder="Name, purpose, reference or amount" aria-label="Search expenses">
            </div>
            <div class="toolbar__filters">
                @if (! $type || in_array($type, Expense::CATEGORISED, true))
                    <select name="category" class="form-select" data-auto-submit aria-label="Category">
                        <option value="">All categories</option>
                        @foreach ($categories->groupBy('type') as $group => $list)
                            <optgroup label="{{ Expense::TYPES[$group]['label'] }}">
                                @foreach ($list as $c) <option value="{{ $c->uid }}" @selected($category?->is($c))>{{ $c->name }}</option> @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                @endif
                <select name="month" class="form-select" data-auto-submit aria-label="Month">
                    @foreach ($months as $key => $label) <option value="{{ $key }}" @selected($month === $key)>{{ $label }}</option> @endforeach
                    @if ($bills)
                        <optgroup label="Credit card bills">
                            @foreach ($bills as $key => $label) <option value="{{ $key }}" @selected($month === $key)>{{ $label }}</option> @endforeach
                        </optgroup>
                    @endif
                </select>
                <nav class="seg" aria-label="Filter by branch">
                    <a href="{{ $link(['branch' => 'this']) }}" class="{{ $everywhere ? '' : 'is-active' }}">This branch</a>
                    <a href="{{ $link(['branch' => 'all']) }}" class="{{ $everywhere ? 'is-active' : '' }}">All branches</a>
                </nav>
            </div>
        </form>

        @if ($expenses->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-shopping-bag-3-line" aria-hidden="true"></i>
                <strong>{{ $filtered ? 'Nothing found' : ($month === 'all' ? 'No expenses yet' : (isset($bills[$month]) ? 'Nothing on this bill' : 'No expenses in ' . $period)) }}</strong>
                <span>{{ $filtered ? 'Try another search, type or month.' : 'The ones you record will be listed here.' }}</span>
            </div>
        @else
            @include('expenses.table')
        @endif
    </section>
@endsection
