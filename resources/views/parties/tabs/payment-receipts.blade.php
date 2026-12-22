@php($mayAdd = $party->is_active || $money['balance'] > 0)
<section class="panel">
    <div class="panel__head {{ $receipts->isEmpty() ? '' : 'panel__head--ruled' }}">
        <h2 class="panel__title">Payment receipts</h2>
        @can('payment-receipts.create')
            @if ($mayAdd) <a href="{{ \App\Support\DocumentLink::to('create', \App\Models\Receipt::class, $party) }}" class="btn btn-outline btn-sm"><i class="ri-add-line"></i> New receipt</a> @endif
        @endcan
    </div>
    @if ($receipts->isEmpty())
        <div class="empty empty--lg">
            <i class="ri-hand-coin-line" aria-hidden="true"></i>
            <strong>No payment receipts yet</strong>
            <span>Payments from {{ $party->displayName() }} will be listed here.</span>
        </div>
    @else
        @include('receipts.table', ['showCustomer' => false, 'inside' => $party])
    @endif
</section>
