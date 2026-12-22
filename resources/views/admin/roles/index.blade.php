@extends('layouts.app')

@section('title', 'Roles & permissions')
@section('subtitle', $roles->count() . ' ' . \Illuminate\Support\Str::plural('role', $roles->count()))

@section('actions')
    <div class="d-flex flex-wrap gap-2">
        @can('roles.create')
            <a href="{{ route('admin.roles.create') }}" class="btn btn-outline"><i class="ri-add-line"></i> New role</a>
        @endcan
        @can('roles.update')
            <a href="{{ route('admin.roles.matrix') }}" class="btn btn-primary">Edit permissions</a>
        @endcan
    </div>
@endsection

@section('content')
    @php $total = $sections->flatten(1)->sum(fn ($row) => count($row['permissions'])); @endphp
    <div class="role-grid">
        @foreach ($roles as $role)
            @php
                $info = config('access.roles')[$role->name] ?? null;
                $initials = collect(explode(' ', $role->name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
            @endphp
            <section class="role-card" style="--role: {{ $info['color'] ?? '#5b5b63' }}">
                <div class="role-card__top">
                    <span class="role-card__badge" aria-hidden="true">{{ $initials }}</span>
                    @unless (\App\Support\Access::isTop($role) && ! auth()->user()->hasTopRole())
                        <div class="role-card__actions">
                            @can('roles.update')
                                <a href="{{ route('admin.roles.edit', $role) }}" class="icon-btn-sm" title="Edit" aria-label="Edit {{ $role->name }}"><i class="ri-pencil-line"></i></a>
                            @endcan
                            @if (! $info && auth()->user()->can('roles.delete'))
                                <form method="POST" action="{{ route('admin.roles.destroy', $role) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="icon-btn-sm icon-btn-sm--danger" title="Delete" aria-label="Delete {{ $role->name }}"
                                        data-confirm="Delete role {{ $role->name }}?" data-confirm-note="This can't be undone." data-confirm-yes="Delete role"><i class="ri-delete-bin-line"></i></button>
                                </form>
                            @endif
                        </div>
                    @endunless
                </div>
                <h2 class="role-card__name">{{ $role->name }}</h2>
                <p class="role-card__about">{{ $info['about'] ?? 'A role you added.' }}</p>
                <p class="role-card__count">{{ $role->permissions->count() }} of {{ $total }} permissions</p>
            </section>
        @endforeach
    </div>

    <section class="panel" aria-labelledby="matrix-heading">
        <div class="panel__head">
            <div>
                <h2 class="panel__title" id="matrix-heading">Permission matrix</h2>
                <p class="panel__desc">What each role can do in each module. Open a module to see what its letters mean.</p>
            </div>
            @can('permissions.view')
                <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline btn-sm">Permission list</a>
            @endcan
        </div>
        @include('admin.roles.matrix-table', ['editing' => false])
    </section>
@endsection
