{{-- Proforma, tax and non tax invoices of a customer. Takes $model and $documents. --}}
<section class="panel">
    <div class="panel__head {{ $documents->isEmpty() ? '' : 'panel__head--ruled' }}">
        <h2 class="panel__title">{{ $model::LABEL }}s</h2>
        @can($model::MODULE . '.create')
            @if ($party->is_active) <a href="{{ \App\Support\DocumentLink::to('create', $model, $party) }}" class="btn btn-outline btn-sm"><i class="ri-add-line"></i> New {{ $model::taxed() === null ? 'proforma' : strtolower($model::LABEL) }}</a> @endif
        @endcan
    </div>
    @if ($documents->isEmpty())
        <div class="empty empty--lg">
            <i class="{{ $tabs[$tab][1] }}" aria-hidden="true"></i>
            <strong>No {{ strtolower($model::LABEL) }}s yet</strong>
            <span>{{ $model::LABEL }}s for {{ $party->displayName() }} will be listed here.</span>
        </div>
    @else
        @include('billing.table', ['showCustomer' => false, 'inside' => $party])
    @endif
</section>
