@extends('layouts.app')

@section('title', 'GST')
@section('subtitle', 'Figures and dates for your GST returns.')

@section('content')
    <section class="panel">
        <div class="empty empty--lg">
            <i class="ri-government-line" aria-hidden="true"></i>
            <strong>No branch files GST</strong>
            <span>Add a GSTIN to a branch, and a financial year with GST returns.</span>
            @can('branches.view') <a href="{{ route('admin.branches.index') }}" class="btn btn-primary mt-3">Open branches</a> @endcan
        </div>
    </section>
@endsection
