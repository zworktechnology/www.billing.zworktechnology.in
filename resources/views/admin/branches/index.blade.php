@extends('layouts.app')

@section('title', 'Branches')
@section('subtitle', 'Offices and locations of your organisation.')

@section('actions')
    @can('branches.create')
        <a href="{{ route('admin.branches.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New branch</a>
    @endcan
@endsection

@php
    $status = request('status');
    $tabs = ['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'];
@endphp

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('admin.branches.index') }}" class="toolbar" role="search">
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <label for="q" class="visually-hidden">Search branches</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name, code, city or GSTIN">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            </div>
            <nav class="seg" aria-label="Filter by status">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('admin.branches.index', array_filter(['q' => request('q'), 'status' => $key])) }}"
                        class="{{ (string) $status === $key ? 'is-active' : '' }}">
                        {{ $label }}
                        @if ($key === '') <span class="text-muted">{{ $counts['all'] }}</span> @endif
                        @if ($key === 'active') <span class="text-muted">{{ $counts['active'] }}</span> @endif
                        @if ($key === 'inactive') <span class="text-muted">{{ $counts['all'] - $counts['active'] }}</span> @endif
                    </a>
                @endforeach
            </nav>
        </form>

        @if ($branches->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-building-2-line"></i>
                @if (request('q') || $status)
                    <strong>No branches match</strong>
                    <span>Try a different search or filter.</span>
                @else
                    <strong>No branches yet</strong>
                    <span>Add your first branch to get started.</span>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Branch</th>
                            <th scope="col">Code</th>
                            <th scope="col">GST</th>
                            <th scope="col">Location</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($branches as $branch)
                            <tr>
                                <td><span class="cell-title">{{ $branch->name }}</span></td>
                                <td><span class="code-tag">{{ $branch->code }}</span></td>
                                <td>
                                    <span class="cell-title">{{ $branch->gstin ?: '—' }}</span>
                                    <span class="cell-sub">{{ ! $branch->files_gst ? "Doesn't file GST" : ($branch->gstin ? 'Files GST' : 'Files GST, GSTIN missing') }}</span>
                                </td>
                                <td>
                                    <span class="cell-title">{{ $branch->location() }}</span>
                                    @if ($branch->pincode)<span class="cell-sub">{{ $branch->pincode }}</span>@endif
                                </td>
                                <td>
                                    <span class="cell-title">{{ $branch->phone ?: '—' }}</span>
                                    @if ($branch->email)<span class="cell-sub">{{ $branch->email }}</span>@endif
                                </td>
                                <td>
                                    @if ($branch->is_active)
                                        <span class="chip chip--ok">Active</span>
                                    @else
                                        <span class="chip chip--muted">Inactive</span>
                                    @endif
                                </td>
                                <td class="actions">
                                    @can('branches.update')
                                        <a href="{{ route('admin.branches.edit', $branch) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $branch->name }}"><i class="ri-pencil-line"></i></a>
                                    @endcan
                                    @can('branches.delete')
                                        <form method="POST" action="{{ route('admin.branches.destroy', $branch) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $branch->name }}"
                                                data-confirm="Delete branch {{ $branch->name }}?" data-confirm-note="This can't be undone." data-confirm-yes="Delete branch"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="table-foot">
                <span>Showing {{ $branches->firstItem() }}–{{ $branches->lastItem() }} of {{ $branches->total() }}</span>
                {{ $branches->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection
