<section class="panel">
    <form method="GET" action="{{ route('customers.tab', [$party, 'ledger']) }}" class="filters" data-filters>
        <div class="toolbar__filters filters__row">
            @include('partials.period')
            <div class="filters__end">
                <a href="{{ route('ledger.index', ['customer' => $party->uid, 'print' => 1] + $period->query()) }}" class="btn btn-outline btn-sm"><i class="ri-printer-line"></i> Print</a>
                <a href="{{ route('ledger.index', ['customer' => $party->uid, 'download' => 'pdf'] + $period->query()) }}" class="btn btn-outline btn-sm"><i class="ri-download-2-line"></i> Download</a>
            </div>
        </div>
    </form>
    @include('ledger.table', ['inside' => $party])
</section>
