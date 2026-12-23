@extends('layouts.app')
@use('App\Support\Money')

@section('title', ucfirst($module))
@section('subtitle', $everywhere ? 'All branches.' : ($branch ? 'Used in ' . $branch->name . '.' : 'Add a branch first.'))

@section('actions')
    @if ($branch)
        @can($module . '.create')
            <a href="{{ route($module . '.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New {{ $type }}</a>
        @endcan
    @endif
@endsection

@php
    $link = fn (array $change) => route($module . '.index', array_filter($change + ['q' => request('q'), 'status' => $status, 'branch' => $everywhere ? 'all' : null]));
@endphp

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route($module . '.index') }}" class="toolbar" role="search">
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <label for="q" class="visually-hidden">Search {{ $module }}</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name, mobile, email or GSTIN">
                @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
                @if ($everywhere) <input type="hidden" name="branch" value="all"> @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                <nav class="seg" aria-label="Filter by branch">
                    <a href="{{ $link(['branch' => null]) }}" class="{{ $everywhere ? '' : 'is-active' }}">This branch</a>
                    <a href="{{ $link(['branch' => 'all']) }}" class="{{ $everywhere ? 'is-active' : '' }}">All branches</a>
                </nav>
                <nav class="seg" aria-label="Filter by status">
                    @foreach (['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label)
                        <a href="{{ $link(['status' => $key]) }}" class="{{ (string) $status === $key ? 'is-active' : '' }}">{{ $label }} <span class="text-muted">{{ $counts[$key] }}</span></a>
                    @endforeach
                </nav>
            </div>
        </form>

        @if ($parties->isEmpty())
            <div class="empty empty--lg">
                <i class="{{ $isVendor ? 'ri-store-2-line' : 'ri-user-star-line' }}"></i>
                @if (request('q') || $status)
                    <strong>No {{ $module }} match</strong>
                    <span>Try a different search or filter.</span>
                @else
                    <strong>No {{ $module }} yet</strong>
                    <span>{{ $everywhere || ! $branch ? 'Add your first one.' : "Add one for {$branch->name}, or look in All branches." }}</span>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table {{ $isVendor ? '' : 'data-table--tight' }}">
                    <thead>
                        <tr>
                            <th scope="col">{{ ucfirst($type) }}</th>
                            <th scope="col">Contact</th>
                            <th scope="col">GST</th>
                            <th scope="col">Location</th>
                            <th scope="col">Branches</th>
                            @unless ($isVendor) <th scope="col" class="num">Balance due</th> @endunless
                            <th scope="col">Status</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parties as $party)
                            <tr>
                                <td>
                                    <a href="{{ route($module . '.show', $party) }}" class="cell-title">{{ $party->displayName() }}</a>
                                    <span class="cell-sub">{{ $party->code() }}{{ $party->company_name && $party->name ? ' · ' . $party->name : '' }}</span>
                                </td>
                                <td>
                                    <span class="cell-title">{{ $party->mobile ?: $party->email }}</span>
                                    @if ($party->mobile && $party->email) <span class="cell-sub">{{ $party->email }}</span> @endif
                                </td>
                                <td>
                                    @if ($party->gstin)
                                        <span class="cell-title">{{ $party->gstin }}</span>
                                        <span class="cell-sub">{{ \App\Models\Party::GST_TREATMENTS[$party->gst_treatment] }}</span>
                                    @else
                                        <span class="text-muted">{{ \App\Models\Party::GST_TREATMENTS[$party->gst_treatment] }}</span>
                                    @endif
                                </td>
                                <td>{{ $party->location() }}</td>
                                <td>
                                    <span class="party-branches">
                                        @foreach ($party->branches->take(3) as $b) <span class="code-tag" title="{{ $b->name }}">{{ $b->code }}</span> @endforeach
                                        @if ($party->branches->count() > 3) <span class="text-muted">+{{ $party->branches->count() - 3 }}</span> @endif
                                    </span>
                                </td>
                                @unless ($isVendor)
                                    <td class="num">
                                        <span class="money {{ round($party->bills_due + $party->old_due, 2) > 0 ? 'cell-title' : 'text-muted' }}">{{ Money::inr(round($party->bills_due + $party->old_due, 2)) }}</span>
                                    </td>
                                @endunless
                                <td><span class="chip {{ $party->is_active ? 'chip--ok' : 'chip--muted' }}">{{ $party->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="actions">
                                    <a href="{{ route($module . '.show', $party) }}" class="icon-btn-sm" title="View" aria-label="View {{ $party->displayName() }}"><i class="ri-eye-line"></i></a>
                                    @can($module . '.update')
                                        <a href="{{ route($module . '.edit', $party) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $party->displayName() }}"><i class="ri-pencil-line"></i></a>
                                    @endcan
                                    @can($module . '.delete')
                                        <form method="POST" action="{{ route($module . '.destroy', $party) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $party->displayName() }}"
                                                data-confirm="Delete {{ $party->displayName() }}?" data-confirm-note="It will be removed from every branch." data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-foot">
                <span>Showing {{ $parties->firstItem() }}–{{ $parties->lastItem() }} of {{ $parties->total() }}</span>
                {{ $parties->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection
