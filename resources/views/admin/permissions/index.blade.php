@extends('layouts.app')

@section('title', 'Permissions')
@section('subtitle', 'Every action a role can be allowed to do, grouped by module.')

@section('actions')
    @can('roles.view')
        <a href="{{ route('admin.roles.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Roles &amp; permissions</a>
    @endcan
@endsection

@section('content')
    <div class="row g-4">
        <div class="col-xl-8 order-2 order-xl-1">
            @if ($groups->isEmpty())
                <section class="panel">
                    <div class="empty empty--lg"><i class="ri-key-line"></i><strong>No permissions yet</strong><span>Run the database seeder to add the built-in ones.</span></div>
                </section>
            @else
                <div class="perm-grid">
                    @foreach ($groups as $module => $permissions)
                        <div class="perm-card">
                            <div class="perm-card__head">
                                <h2 class="perm-card__title">{{ \App\Support\Access::moduleLabel($module) }}</h2>
                                <span class="chip chip--muted">{{ $permissions->count() }}</span>
                            </div>
                            <div class="perm-card__body">
                                @foreach ($permissions as $permission)
                                    @php $system = \App\Support\Access::isSystem($permission->name); @endphp
                                    <div class="perm-row">
                                        <div class="perm-row__name">
                                            <span class="cell-title">{{ \Illuminate\Support\Str::headline(\App\Support\Access::action($permission->name)) }}</span>
                                            <span class="cell-sub">{{ $permission->name }}</span>
                                        </div>
                                        <small>{{ $permission->roles_count }} {{ \Illuminate\Support\Str::plural('role', $permission->roles_count) }}</small>
                                        @if ($system)
                                            <span class="icon-btn-sm is-disabled" title="Built in" aria-label="Built in"><i class="ri-lock-line"></i></span>
                                        @else
                                            @can('permissions.delete')
                                                <form method="POST" action="{{ route('admin.permissions.destroy', $permission) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="icon-btn-sm icon-btn-sm--danger" aria-label="Delete {{ $permission->name }}"
                                                        data-confirm="Delete {{ $permission->name }}?" data-confirm-note="It will be removed from {{ $permission->roles_count }} {{ \Illuminate\Support\Str::plural('role', $permission->roles_count) }}." data-confirm-yes="Delete permission"><i class="ri-delete-bin-line"></i></button>
                                                </form>
                                            @endcan
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="col-xl-4 order-1 order-xl-2">
            @can('permissions.create')
                <section class="panel" aria-labelledby="add-heading">
                    <div class="panel__head">
                        <div>
                            <h2 class="panel__title" id="add-heading">Add permission</h2>
                            <p class="panel__desc">Saved as <code>module.action</code>, e.g. <code>reports.export</code>.</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.permissions.store') }}" data-submit-once novalidate>
                        @csrf
                        <div class="panel__body">
                            <div class="mb-3">
                                <label for="module" class="form-label">Module</label>
                                <input type="text" id="module" name="module" list="module-list" maxlength="40" required autocapitalize="none" spellcheck="false"
                                    class="form-control @if ($errors->permission->has('module')) is-invalid @endif" value="{{ old('module') }}" placeholder="e.g. reports">
                                <datalist id="module-list">
                                    @foreach ($modules as $m) <option value="{{ $m }}"> @endforeach
                                </datalist>
                                @if ($errors->permission->has('module')) <div class="invalid-feedback">{{ $errors->permission->first('module') }}</div> @endif
                            </div>
                            <div>
                                <label for="action" class="form-label">Action</label>
                                <input type="text" id="action" name="action" maxlength="40" required autocapitalize="none" spellcheck="false"
                                    class="form-control @if ($errors->permission->hasAny(['action', 'name'])) is-invalid @endif" value="{{ old('action') }}" placeholder="e.g. export">
                                @if ($errors->permission->hasAny(['action', 'name']))
                                    <div class="invalid-feedback">{{ $errors->permission->first('action') ?: $errors->permission->first('name') }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="panel__foot">
                            <span>{{ $total }} in total</span>
                            <button type="submit" class="btn btn-primary"><i class="ri-add-line"></i> Add</button>
                        </div>
                    </form>
                </section>
            @endcan

            <section class="panel">
                <div class="panel__body">
                    <ul class="pw-tips">
                        <li><i class="ri-lock-line"></i><span>Built-in permissions protect the panel's own pages and can't be deleted.</span></li>
                        <li><i class="ri-shield-star-line"></i><span>Only a <strong>{{ implode(' or ', \App\Support\Access::topRoles()) }}</strong> can change what those two roles can do.</span></li>
                        <li><i class="ri-shield-user-line"></i><span>Give permissions to people through <a href="{{ route('admin.roles.index') }}">roles</a>.</span></li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
@endsection
