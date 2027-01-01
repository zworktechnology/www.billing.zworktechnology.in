@extends('layouts.app')

@section('title', 'Payment receipts')
@section('subtitle', $everywhere ? ($here || ! $branch ? 'All branches.' : 'None in ' . $branch->name . ', so all branches are shown.') : ($branch ? 'Received in ' . $branch->name . '.' : 'Add a branch first.'))

@section('actions')
    @if ($branch)
        <div class="d-flex gap-2">
            @can('payment-receipts.download')
                @include('reports.download', ['route' => 'payment-receipts.report', 'keep' => $filters->query()])
            @endcan
            @can('payment-receipts.create')
                <a href="{{ route('payment-receipts.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New receipt</a>
            @endcan
        </div>
    @endif
@endsection

@section('content')
    <dl class="panel statement statement--3">
        @foreach ($figures as $label => [$value, $hint])
            <div>
                <dt>{{ $label }}</dt>
                <dd class="statement__value money">{{ $value }}</dd>
                <dd class="statement__hint">{{ $hint }}</dd>
            </div>
        @endforeach
    </dl>

    <section class="panel">
        @include('partials.list-filters', ['route' => 'payment-receipts.index', 'found' => $receipts->total(), 'hint' => 'Receipt, invoice, customer or reference'])

        @if ($receipts->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-hand-coin-line" aria-hidden="true"></i>
                @php([$title, $hint] = $filters->nothing('payment receipts', 'Payments you record will be listed here.'))
                <strong>{{ $title }}</strong>
                <span>{{ $hint }}</span>
            </div>
        @else
            @include('receipts.table', ['showCustomer' => true])
        @endif
    </section>
@endsection
