@extends('layouts.app')

@section('title', $role->exists ? 'Edit role' : 'New role')
@section('subtitle', $role->exists ? $role->name : 'Name the role and choose what it can do.')

@section('actions')
    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> All roles</a>
@endsection

@section('content')
    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" data-submit-once novalidate>
        @csrf
        @if ($role->exists) @method('PUT') @endif

        <section class="panel">
            <div class="panel__body">
                <div class="form-section">
                    <div class="row">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Role name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" maxlength="60" required @unless ($role->exists) autofocus @endunless
                                class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $role->name) }}" @readonly(\App\Support\Access::isBuiltIn($role->name)) placeholder="e.g. Branch Manager">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            @if (\App\Support\Access::isBuiltIn($role->name)) <div class="form-text">Built-in role, so its name can't be changed.</div> @endif
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
                        <div>
                            <h2 class="form-section__title mb-1">Permissions</h2>
                            <p class="text-muted mb-0" style="font-size:12.5px">Tick what people with this role can do.</p>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm" data-check-all="all"><i class="ri-checkbox-multiple-line"></i> Select all</button>
                    </div>

                    @error('permissions.*') <div class="alert alert-danger py-2">{{ $message }}</div> @enderror

                    @if ($groups->isEmpty())
                        <div class="empty"><i class="ri-key-line"></i>No permissions exist yet.</div>
                    @else
                        <div class="perm-grid">
                            @foreach ($groups as $module => $permissions)
                                <div class="perm-card">
                                    <div class="perm-card__head">
                                        <h3 class="perm-card__title">{{ \App\Support\Access::moduleLabel($module) }}</h3>
                                        <button type="button" class="link-btn" data-check-all="{{ $module }}">Toggle all</button>
                                    </div>
                                    <div class="perm-card__body">
                                        @foreach ($permissions as $permission)
                                            @php
                                                $fixed = \App\Support\Access::isFixed($role, $permission->name);
                                                $locked = $fixed || ! $grantable->contains($permission->name);
                                            @endphp
                                            <label class="perm-check {{ $locked ? 'is-locked' : '' }}" @if ($locked) title="{{ $fixed ? 'Always on for this role, so nobody is locked out.' : "You don't have this permission, so you can't change it." }}" @endif>
                                                <input type="checkbox" class="form-check-input" name="permissions[]" value="{{ $permission->name }}"
                                                    data-check-group="{{ $module }}" @checked($fixed || in_array($permission->name, $selected, true)) @disabled($locked)>
                                                <span>{{ \Illuminate\Support\Str::headline(\App\Support\Access::action($permission->name)) }}</span>
                                                <small>{{ $permission->name }}</small>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="panel__foot">
                <span><i class="ri-information-line"></i> Changes apply to everyone with this role straight away.</span>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.roles.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary"><i class="ri-save-3-line"></i> {{ $role->exists ? 'Save changes' : 'Create role' }}</button>
                </div>
            </div>
        </section>
    </form>
@endsection
