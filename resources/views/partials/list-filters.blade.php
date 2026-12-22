{{-- The filters above an invoice or receipt list. Takes $route, $filters (ListFilters), $customers, $everywhere, $here, $total,
     $hint (what the search finds), $sums (label => amount of what was found) and $found (how many). --}}
@use('App\Support\Money')
@php($keep = $filters->query())
<form method="GET" action="{{ route($route) }}" class="filters" role="search" data-filters>
    <input type="hidden" name="branch" value="{{ $everywhere ? 'all' : 'this' }}">
    <div class="toolbar__filters filters__row">
        <div class="toolbar__search">
            <i class="ri-search-line" aria-hidden="true"></i>
            <input type="search" name="q" value="{{ $filters->search }}" class="form-control" placeholder="{{ $hint }}" aria-label="Search">
        </div>
        <select name="customer" class="form-select" data-auto-submit data-search-hint="Name, code or mobile" data-empty="No customer found" aria-label="Customer">
            <option value="">All customers</option>
            @foreach ($customers as $c)
                <option value="{{ $c->uid }}" data-note="{{ implode(' · ', array_filter([$c->code(), $c->city])) }}" data-search="{{ $c->name }} {{ $c->mobile }}" @selected($filters->customer?->is($c))>{{ $c->displayName() }}</option>
            @endforeach
        </select>
        <select name="period" class="form-select" data-auto-submit="dates" aria-label="Dates">
            <option value="">All dates</option>
            @foreach ($filters->periods() as $key => $label) <option value="{{ $key }}" @selected($filters->period === (string) $key)>{{ $label }}</option> @endforeach
        </select>
        <div class="filters__dates" data-dates @if ($filters->period !== 'dates') hidden @endif>
            <input type="date" name="from" value="{{ $keep['from'] ?? '' }}" class="form-control" aria-label="From date">
            <span>to</span>
            <input type="date" name="to" value="{{ $keep['to'] ?? '' }}" class="form-control" aria-label="To date">
            <button type="submit" class="btn btn-primary btn-sm">Show</button>
        </div>
        @foreach ($filters->selects as $name => $select)
            <select name="{{ $name }}" class="form-select" data-auto-submit aria-label="{{ ucfirst($name) }}">
                <option value="">{{ $select['label'] }}</option>
                @foreach ($select['options'] as $key => $label) <option value="{{ $key }}" @selected($filters->chosen[$name] === (string) $key)>{{ $label }}</option> @endforeach
            </select>
        @endforeach
        @if ($filters->any())
            <a href="{{ route($route, ['branch' => $everywhere ? 'all' : 'this']) }}" class="filters__clear"><i class="ri-close-line" aria-hidden="true"></i> Clear</a>
        @endif
        <nav class="seg" aria-label="Filter by branch">
            <a href="{{ route($route, ['branch' => 'this'] + $keep) }}" class="{{ $everywhere ? '' : 'is-active' }}">This branch {{ $here }}</a>
            <a href="{{ route($route, ['branch' => 'all'] + $keep) }}" class="{{ $everywhere ? 'is-active' : '' }}">All branches {{ $total }}</a>
        </nav>
    </div>
</form>
@if ($sums && $found)
    <p class="filters__sums"><span>{{ $found }} found</span>@foreach ($sums as $label => $sum) <span>{{ $label }} <strong class="money">{{ Money::inr($sum) }}</strong></span>@endforeach</p>
@endif
