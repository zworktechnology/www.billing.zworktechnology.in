@extends('layouts.app')

@section('title', $model::LABEL . 's')
@section('subtitle', $everywhere ? ($here || ! $branch ? 'All branches.' : 'None in ' . $branch->name . ', so all branches are shown.') : ($branch ? 'Made in ' . $branch->name . '.' : 'Add a branch first.'))

@section('actions')
    @if ($branch)
        @can($model::MODULE . '.create')
            <a href="{{ route($model::MODULE . '.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New {{ $model::taxed() === null ? 'proforma' : strtolower($model::LABEL) }}</a>
        @endcan
    @endif
@endsection

@php
    $what = strtolower($model::LABEL) . 's';
@endphp

@section('content')
    <dl class="panel statement {{ count($figures) === 3 ? 'statement--3' : '' }}">
        @foreach ($figures as $label => [$value, $hint])
            <div>
                <dt>{{ $label }}</dt>
                <dd class="statement__value money">{{ $value }}</dd>
                <dd class="statement__hint">{{ $hint }}</dd>
            </div>
        @endforeach
    </dl>

    <section class="panel">
        @include('partials.list-filters', ['route' => $model::MODULE . '.index', 'found' => $documents->total(), 'hint' => $model::taxed() === null ? 'Number or customer' : 'Number, project code or customer'])

        @if ($documents->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-file-list-3-line" aria-hidden="true"></i>
                <strong>{{ $filters->any() ? 'Nothing found' : 'No ' . $what . ' yet' }}</strong>
                <span>{{ $filters->any() ? 'Try another search or filter.' : 'The ones you make will be listed here.' }}</span>
            </div>
        @else
            @include('billing.table', ['showCustomer' => true])
        @endif
    </section>
@endsection
