@extends('layouts.app')

@use('App\Models\Domain')

@section('title', 'Domains')
@section('subtitle', 'Domains and servers customers renew every year. You are reminded ' . Domain::REMIND_DAYS . ' days before.')

@section('actions')
    @if ($branch)
        @can('domains.create')
            <a href="{{ route('domains.create') }}" class="btn btn-primary"><i class="ri-add-line"></i> New domain</a>
        @endcan
    @endif
@endsection

@php
    $link = fn (array $change) => route('domains.index', array_filter($change + ['q' => request('q'), 'show' => $filter, 'branch' => $only ? 'this' : null]));
@endphp

@section('content')
    <section class="panel">
        <form method="GET" action="{{ route('domains.index') }}" class="toolbar" role="search">
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <label for="q" class="visually-hidden">Search domains</label>
                <input type="search" id="q" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" class="form-control" placeholder="Search domain, customer or mobile">
                @if ($filter) <input type="hidden" name="show" value="{{ $filter }}"> @endif
                @if ($only) <input type="hidden" name="branch" value="this"> @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                <nav class="seg" aria-label="Filter by branch">
                    <a href="{{ $link(['branch' => null]) }}" class="{{ $only ? '' : 'is-active' }}">All branches</a>
                    <a href="{{ $link(['branch' => 'this']) }}" class="{{ $only ? 'is-active' : '' }}">This branch</a>
                </nav>
                <nav class="seg" aria-label="Filter by status">
                    @foreach (\App\Http\Controllers\Billing\DomainController::FILTERS as $key => $label)
                        <a href="{{ $link(['show' => $key]) }}" class="{{ $filter === $key ? 'is-active' : '' }}">{{ $label }} <span class="text-muted">{{ $counts[$key] }}</span></a>
                    @endforeach
                </nav>
            </div>
        </form>

        @if ($domains->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-global-line" aria-hidden="true"></i>
                <strong>{{ match (true) { filled(request('q')) => 'Nothing found', $filter === 'due' => 'Nothing to bill now', $filter === 'unpaid' => 'Everything billed is paid', $filter === 'stopped' => 'Nothing is stopped', default => 'No domains yet' } }}</strong>
                <span>{{ filled(request('q')) || $filter ? 'Try another search or filter.' : 'Add a customer\'s domain or server with its renewal date.' }}</span>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table data-table--tight">
                    <thead>
                        <tr>
                            <th scope="col">Domain</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Domain renewal</th>
                            <th scope="col">Server renewal</th>
                            <th scope="col">Last bill</th>
                            <th scope="col">Branch</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td><a href="{{ route('domains.show', $domain) }}" class="cell-title">{{ $domain->name }}</a> @unless ($domain->is_active) <span class="chip chip--muted">Stopped</span> @endunless</td>
                                <td>{{ $domain->party->displayName() }} @if ($domain->party->mobile) <span class="cell-sub">{{ $domain->party->mobile }}</span> @endif</td>
                                @foreach (Domain::SERVICES as $service => $name)
                                    <td>@if (in_array($service, $domain->services(), true)) @include('domains.when') @else <span class="text-muted">Not with us</span> @endif</td>
                                @endforeach
                                <td>
                                    @forelse ($domain->lastBills() as $bill)
                                        <div @class(['mt-2' => ! $loop->first])><span class="d-block text-nowrap">{{ $bill->payable()?->number ?? $bill->bill_number ?? 'Marked by hand' }}</span><span class="chip {{ $bill->payment()[1] }}">{{ $bill->payment()[0] }}</span></div>
                                    @empty
                                        <span class="text-muted">—</span>
                                    @endforelse
                                </td>
                                <td><span class="code-tag" title="{{ $domain->branch->name }}">{{ $domain->branch->code }}</span></td>
                                <td class="actions">
                                    <a href="{{ route('domains.show', $domain) }}" class="icon-btn-sm" title="View" aria-label="View {{ $domain->name }}"><i class="ri-eye-line"></i></a>
                                    @can('domains.update')
                                        <a href="{{ route('domains.edit', $domain) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $domain->name }}"><i class="ri-pencil-line"></i></a>
                                    @endcan
                                    @can('domains.delete')
                                        <form method="POST" action="{{ route('domains.destroy', $domain) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $domain->name }}"
                                                data-confirm="Delete {{ $domain->name }}?" data-confirm-note="You will not be reminded of its renewals any more. Its invoices stay." data-confirm-yes="Delete"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-foot">
                <span>Showing {{ $domains->firstItem() }}–{{ $domains->lastItem() }} of {{ $domains->total() }}</span>
                {{ $domains->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection
