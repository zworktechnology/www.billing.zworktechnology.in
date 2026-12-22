@use('App\Support\Money')
<section class="panel">
    <div class="panel__head {{ $expenses->isEmpty() ? '' : 'panel__head--ruled' }}">
        <div>
            <h2 class="panel__title">{{ $isVendor ? 'Paid to ' : 'Spent on ' }}{{ $party->displayName() }}</h2>
            @if ($expenses->isNotEmpty()) <p class="panel__desc">{{ Money::inr($spent) }} in {{ $expenses->total() }} {{ Str::plural('expense', $expenses->total()) }}, all branches</p> @endif
        </div>
        @can('expenses.create')
            @if ($party->is_active) <a href="{{ route('expenses.create', ['type' => 'client', $type => $party->uid]) }}" class="btn btn-outline btn-sm"><i class="ri-add-line"></i> New expense</a> @endif
        @endcan
    </div>
    @if ($expenses->isEmpty())
        <div class="empty empty--lg">
            <i class="ri-shopping-bag-3-line" aria-hidden="true"></i>
            <strong>No expenses yet</strong>
            <span>{{ $isVendor ? 'Expenses paid to this vendor will be listed here.' : 'What you pay for this customer, like their domain or ads, will be listed here.' }}</span>
        </div>
    @else
        @include('expenses.table')
    @endif
</section>
