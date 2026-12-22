{{-- What a vendor was paid. Takes $party, $performance and $period. --}}
@use('App\Support\Money')
@php
    $chart = $performance->vendorChart($party);
    $for = $performance->paidFor($party);
@endphp
<div class="dash-row">
    <section class="panel dash-row__wide">
        <div class="panel__head"><div><h2 class="panel__title">Paid by month</h2><p class="panel__desc">All branches</p></div>@include('parties.period-form')</div>
        <div class="panel__body">@include('partials.month-chart')</div>
    </section>
    <section class="panel">
        <div class="panel__head"><div><h2 class="panel__title">Who it was for</h2><p class="panel__desc">{{ Money::inr($for->sum()) }} in these dates</p></div></div>
        <div class="panel__body">
            @if ($for->isEmpty())
                <div class="empty"><i class="ri-shopping-bag-3-line"></i>Nothing paid in these dates.</div>
            @else
                @include('partials.bars', ['bars' => $for->take(8)->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values(), 'color' => 'spent'])
            @endif
        </div>
    </section>
</div>
