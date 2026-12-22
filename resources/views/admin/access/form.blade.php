@extends('layouts.app')

@section('title', $user->exists ? 'Edit access' : 'Give access')
@section('subtitle', $user->exists ? $user->name . ' · @' . $user->username : 'Fill in their details. They’ll get a WhatsApp link to set a password and activate the account.')

@section('actions')
    <a href="{{ route('admin.access.index') }}" class="btn btn-outline"><i class="ri-arrow-left-line"></i> Back to access</a>
@endsection

@php
    $field = fn (string $name) => old($name, $user->{$name});
    $selectedRoles = old('roles', $user->exists ? $user->roles->pluck('name')->all() : []);
    $selectedBranches = (array) old('branches', $user->exists ? $user->branches->pluck('uid')->all() : []);
    $heldElsewhere = $user->exists ? $user->roles->pluck('name')->diff($roles->pluck('name')) : collect();
@endphp

@section('content')
    <form method="POST" action="{{ $user->exists ? route('admin.access.update', $user) : route('admin.access.store') }}" data-submit-once novalidate>
        @csrf
        @if ($user->exists) @method('PUT') @endif

        <div class="row g-4">
            <div class="col-xl-8">
                <section class="panel">
                    <div class="panel__body">
                        <div class="form-section">
                            <h2 class="form-section__title">Person</h2>
                            <div class="row g-3">
                                <div class="col-md-7">
                                    <label for="name" class="form-label">Full name <span class="text-danger">*</span></label>
                                    <input type="text" id="name" name="name" maxlength="100" required @unless ($user->exists) autofocus @endunless autocomplete="off"
                                        class="form-control @error('name') is-invalid @enderror" value="{{ $field('name') }}" placeholder="e.g. Asha Raman"
                                        data-username-source>
                                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-5">
                                    <label for="designation" class="form-label">Designation</label>
                                    <input type="text" id="designation" name="designation" maxlength="100" autocomplete="off"
                                        class="form-control @error('designation') is-invalid @enderror" value="{{ $field('designation') }}" placeholder="e.g. Accounts Executive">
                                    @error('designation') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                                    <div class="input-group has-validation">
                                        <span class="input-group-text">@</span>
                                        <input type="text" id="username" name="username" maxlength="30" required autocomplete="off" spellcheck="false" autocapitalize="none"
                                            class="form-control @error('username') is-invalid @enderror" value="{{ $field('username') }}"
                                            data-username-target data-check-url="{{ route('admin.access.username') }}" data-ignore="{{ $user->uid }}"
                                            @if ($user->exists) data-touched="1" @endif>
                                        @error('username') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="form-text" data-username-hint>
                                        {{ $user->exists ? 'They sign in with this username.' : 'Filled in from the name as you type. You can change it.' }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h2 class="form-section__title">Contact</h2>
                            @unless ($waiting)
                                <p class="form-text mt-0 mb-3"><i class="ri-lock-line"></i> This account is active. Only {{ \Illuminate\Support\Str::of($user->name)->before(' ') }} can change the email and WhatsApp number, from their profile (verified by code).</p>
                            @endunless
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="mobile" class="form-label">WhatsApp number <span class="text-danger">*</span></label>
                                    <div class="input-group has-validation">
                                        <span class="input-group-text">+91</span>
                                        <input type="tel" id="mobile" name="mobile" maxlength="14" inputmode="numeric" required autocomplete="off"
                                            class="form-control @error('mobile') is-invalid @enderror" value="{{ $field('mobile') }}" placeholder="98765 43210" @disabled(! $waiting)>
                                        @error('mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    @if ($waiting)<div class="form-text">The activation link is sent here.</div>@endif
                                    @unless ($waiting)<input type="hidden" name="mobile" value="{{ $user->mobile }}">@endunless
                                </div>
                                <div class="col-md-6">
                                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" id="email" name="email" maxlength="255" required autocomplete="off"
                                        class="form-control @error('email') is-invalid @enderror" value="{{ $field('email') }}" placeholder="name@company.com" @disabled(! $waiting)>
                                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    @unless ($waiting)<input type="hidden" name="email" value="{{ $user->email }}">@endunless
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h2 class="form-section__title">Roles</h2>
                            @if ($self)
                                <p class="form-text mt-0"><i class="ri-lock-line"></i> You can't change your own roles.</p>
                            @endif
                            @error('roles.*') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                            @if ($roles->isEmpty())
                                <p class="form-text mt-0">No roles you can give yet. @can('roles.create')<a href="{{ route('admin.roles.create') }}">Create a role</a>@endcan</p>
                            @else
                                <div class="choice-grid">
                                    @foreach ($roles as $role)
                                        <label class="choice @if ($self) is-locked @endif">
                                            <input type="checkbox" name="roles[]" value="{{ $role->name }}" @checked(in_array($role->name, $selectedRoles, true)) @disabled($self)>
                                            <span>
                                                <strong>{{ $role->name }}</strong>
                                                <small>{{ $role->permissions->count() . ' ' . \Illuminate\Support\Str::plural('permission', $role->permissions->count()) }}</small>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            @if ($heldElsewhere->isNotEmpty())
                                <p class="form-text mb-0 mt-2">Also has {{ $heldElsewhere->implode(', ') }} — you can't change {{ $heldElsewhere->count() === 1 ? 'that role' : 'those roles' }}.</p>
                            @endif
                        </div>

                        <div class="form-section">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                <h2 class="form-section__title m-0">Branches</h2>
                                @if ($branches->count() > 6)
                                    <input type="search" class="form-control form-control-sm" style="max-width:220px" placeholder="Filter branches" data-choice-filter="branches" aria-label="Filter branches">
                                @endif
                            </div>
                            @error('branches.*') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                            @if ($branches->isEmpty())
                                <p class="form-text mt-0">No branches yet. @can('branches.create')<a href="{{ route('admin.branches.create') }}">Add a branch</a>@endcan</p>
                            @else
                                <div class="choice-grid" data-choice-list="branches">
                                    @foreach ($branches as $branch)
                                        <label class="choice" data-choice-text="{{ mb_strtolower($branch->name . ' ' . $branch->code) }}">
                                            <input type="checkbox" name="branches[]" value="{{ $branch->uid }}" @checked(in_array($branch->uid, $selectedBranches, true))>
                                            <span>
                                                <strong>{{ $branch->name }}</strong>
                                                <small>{{ $branch->code }}@unless ($branch->is_active) · inactive @endunless</small>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-xl-4">
                <section class="panel">
                    <div class="panel__body">
                        @if ($waiting)
                            <div class="form-section">
                                <h2 class="form-section__title">Activation link</h2>
                                <label for="valid_hours" class="form-label">Link stays valid for</label>
                                <select id="valid_hours" name="valid_hours" class="form-select @error('valid_hours') is-invalid @enderror">
                                    @foreach ($validity as $hours => $label)
                                        <option value="{{ $hours }}" @selected((int) old('valid_hours', $invitation->valid_hours) === $hours)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('valid_hours') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                <div class="form-text">The link works once. Resending replaces it with a new one.</div>
                            </div>
                        @else
                            <input type="hidden" name="valid_hours" value="{{ $invitation->valid_hours ?: \App\Models\UserInvitation::DEFAULT_VALIDITY }}">
                        @endif

                        <div class="form-section">
                            <h2 class="form-section__title">Note</h2>
                            <label for="note" class="visually-hidden">Note</label>
                            <textarea id="note" name="note" rows="4" maxlength="1000" class="form-control @error('note') is-invalid @enderror"
                                placeholder="Why they need access, who asked, …" @disabled(! $waiting)>{{ old('note', $invitation->note) }}</textarea>
                            @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text">Only admins see this. It is not sent to the person.</div>
                        </div>

                        @if ($waiting)
                            <div class="howto">
                                <h3><i class="ri-whatsapp-line"></i> What happens next</h3>
                                <ol>
                                    <li>The account is created, switched off.</li>
                                    <li>They get a WhatsApp message with an “Activate” link.</li>
                                    <li>They choose a password. The account switches on.</li>
                                    <li>From then on: password + WhatsApp code to sign in.</li>
                                </ol>
                            </div>
                        @endif
                    </div>
                    <div class="panel__foot">
                        <div class="d-flex gap-2 ms-auto">
                            <a href="{{ route('admin.access.index') }}" class="btn btn-outline">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                @if ($user->exists)
                                    <i class="ri-save-3-line"></i> Save changes
                                @else
                                    <i class="ri-send-plane-line"></i> Create &amp; send link
                                @endif
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </form>
@endsection
