@extends('layouts.app')

@section('title', 'Access')
@section('subtitle', 'Give people access. They get a WhatsApp link to set their password and activate their account.')

@section('actions')
    @can('access.create')
        <a href="{{ route('admin.access.create') }}" class="btn btn-primary"><i class="ri-user-add-line"></i> Give access</a>
    @endcan
@endsection

@php
    $tabs = ['' => 'All'] + \App\Http\Controllers\Admin\AccessController::STATUSES;
    $chip = ['pending' => 'warn', 'expired' => 'danger', 'active' => 'ok', 'suspended' => 'muted'];
@endphp

@section('content')

    <section class="panel">
        <form method="GET" action="{{ route('admin.access.index') }}" class="toolbar toolbar--wrap" role="search">
            <div class="toolbar__search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <label for="q" class="visually-hidden">Search people</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name, username, email or phone">
                @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            </div>
            <nav class="seg" aria-label="Filter by status">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('admin.access.index', array_filter(['q' => request('q'), 'status' => $key])) }}"
                        class="{{ (string) $status === $key ? 'is-active' : '' }}">
                        {{ $label }} <span class="text-muted">{{ $counts[$key ?: 'all'] }}</span>
                    </a>
                @endforeach
            </nav>
        </form>

        @if ($users->isEmpty())
            <div class="empty empty--lg">
                <i class="ri-user-shared-line"></i>
                @if (request('q') || $status)
                    <strong>No one matches</strong>
                    <span>Try a different search or filter.</span>
                @else
                    <strong>No one here yet</strong>
                    <span>Use “Give access” to invite your first user.</span>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Person</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Roles</th>
                            <th scope="col">Branches</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="actions"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $u)
                            @php
                                $st = $u->accessStatus();
                                $inv = $u->invitation;
                                $isSelf = auth()->user()->is($u);
                            @endphp
                            <tr>
                                <td>
                                    <div class="person">
                                        @include('partials.avatar', ['user' => $u, 'class' => 'person__avatar'])
                                        <div>
                                            <span class="cell-title">{{ $u->name }} @if ($isSelf)<span class="chip chip--primary ms-1">You</span>@endif</span>
                                            <span class="cell-sub">{{ '@' . $u->username }}@if ($u->designation) · {{ $u->designation }}@endif</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="cell-title text-nowrap">{{ $u->mobile }}</span>
                                    <span class="cell-sub">{{ $u->email }}</span>
                                </td>
                                <td>
                                    @forelse ($u->roles as $role)
                                        <span class="chip chip--primary mb-1">{{ $role->name }}</span>
                                    @empty
                                        <span class="cell-sub">No role</span>
                                    @endforelse
                                </td>
                                <td>
                                    @if ($u->branches->isEmpty())
                                        <span class="cell-sub">—</span>
                                    @else
                                        <span class="cell-title">{{ $u->branches->take(2)->pluck('name')->implode(', ') }}</span>
                                        @if ($u->branches->count() > 2)<span class="cell-sub">+{{ $u->branches->count() - 2 }} more</span>@endif
                                    @endif
                                </td>
                                <td>
                                    <span class="chip chip--{{ $chip[$st] }}">{{ \App\Http\Controllers\Admin\AccessController::STATUSES[$st] }}</span>
                                    @if ($st === 'pending')
                                        <span class="cell-sub">Link expires {{ $inv->expires_at->diffForHumans() }}</span>
                                    @elseif ($st === 'expired')
                                        <span class="cell-sub">Expired {{ $inv->expires_at->diffForHumans() }}</span>
                                    @elseif ($st === 'active' && $u->last_login_at)
                                        <span class="cell-sub">Last sign-in {{ $u->last_login_at->diffForHumans() }}</span>
                                    @endif
                                    @if (in_array($st, ['pending', 'expired'], true) && $inv->last_error)
                                        <span class="cell-sub text-danger" title="{{ $inv->last_error }}"><i class="ri-error-warning-line"></i> WhatsApp not delivered</span>
                                    @endif
                                </td>
                                <td class="actions">
                                    <div class="d-flex gap-1 justify-content-end">
                                        @if (in_array($st, ['pending', 'expired'], true))
                                            @can('access.create')
                                                <form method="POST" action="{{ route('admin.access.resend', $u) }}">
                                                    @csrf
                                                    <button type="submit" class="icon-btn-sm" title="Resend activation link" aria-label="Resend activation link to {{ $u->name }}"><i class="ri-whatsapp-line"></i></button>
                                                </form>
                                            @endcan
                                        @endif
                                        @can('access.update')
                                            <a href="{{ route('admin.access.edit', $u) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $u->name }}"><i class="ri-pencil-line"></i></a>
                                            @if ($st === 'active' && ! $isSelf)
                                                <form method="POST" action="{{ route('admin.access.suspend', $u) }}">
                                                    @csrf @method('PATCH')
                                                    <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Suspend" aria-label="Suspend {{ $u->name }}"
                                                        data-confirm="Suspend {{ $u->name }}?" data-confirm-note="They will be signed out everywhere and can't sign in until restored." data-confirm-yes="Suspend"><i class="ri-user-forbid-line"></i></button>
                                                </form>
                                            @elseif ($st === 'suspended')
                                                <form method="POST" action="{{ route('admin.access.restore', $u) }}">
                                                    @csrf @method('PATCH')
                                                    <button type="submit" class="icon-btn-sm" title="Restore access" aria-label="Restore access for {{ $u->name }}"><i class="ri-user-follow-line"></i></button>
                                                </form>
                                            @endif
                                        @endcan
                                        @if (in_array($st, ['pending', 'expired'], true))
                                            @can('access.delete')
                                                <form method="POST" action="{{ route('admin.access.destroy', $u) }}">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Cancel invitation" aria-label="Cancel invitation for {{ $u->name }}"
                                                        data-confirm="Remove the invitation for {{ $u->name }}?" data-confirm-note="Their unused account is removed and the link stops working." data-confirm-yes="Remove invitation"><i class="ri-close-circle-line"></i></button>
                                                </form>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-foot">
                <span>Showing {{ $users->firstItem() }}–{{ $users->lastItem() }} of {{ $users->total() }}</span>
                {{ $users->links('pagination::simple-bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection
