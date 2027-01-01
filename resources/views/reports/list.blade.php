{{-- The list of a month on A4 paper. Takes $back and everything ListReport makes. --}}
@extends('layouts.app')

@section('title', $title . ' report')
@section('subtitle', $period . ', ' . $where . '.')

@include('billing.paper-assets')

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ $back }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> {{ $title }}</a>
        @include('reports.actions')
    </div>
@endsection

@section('content')
    <div class="paper-frame paper-frame--middle" data-paper-frame>
        @include('reports.paper', ['heading' => Str::title($title), 'under' => $period, 'what' => 'report', 'size' => 'paper__ledger paper__names'])
    </div>
@endsection
