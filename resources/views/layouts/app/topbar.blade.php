@php
    $me = auth()->user();
    $branchService = app(\App\Services\CurrentBranch::class);
    $currentBranch = $branchService->get($me);
    $branches = $branchService->available($me);
@endphp

<header class="app-topbar">
    <button type="button" class="app-icon-btn d-lg-none" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open menu">
        <i class="ri-menu-2-line"></i>
    </button>

    <nav class="app-crumbs" aria-label="Breadcrumb">
        <a href="{{ route('home') }}"><i class="ri-home-5-line" aria-hidden="true"></i><span class="visually-hidden">Home</span></a>
        @if ($section = \App\Support\Navigation::current())
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i><span>{{ $section }}</span>
        @endif
        <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
        <span aria-current="page">@yield('title')</span>
    </nav>

    <div class="app-topbar__right">
        <div class="dropdown">
            <button type="button" class="branch-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                aria-label="Switch branch{{ $currentBranch ? ', current: ' . $currentBranch->name : '' }}">
                <span class="branch-btn__icon" aria-hidden="true"><i class="ri-building-2-line"></i></span>
                <span class="branch-btn__text d-none d-sm-flex">
                    <small>Branch</small>
                    <strong>{{ $currentBranch?->name ?? 'No branch' }}</strong>
                </span>
                <i class="ri-arrow-down-s-line" aria-hidden="true"></i>
            </button>

            <div class="dropdown-menu dropdown-menu-end app-menu branch-menu">
                <div class="branch-menu__head">
                    <strong>Switch branch</strong>
                    <small class="text-muted">{{ $branches->count() }} available</small>
                </div>

                @if ($branches->count() > 1)
                    <div class="branch-menu__search">
                        <i class="ri-search-line" aria-hidden="true"></i>
                        <input type="search" class="form-control" placeholder="Find a branch" aria-label="Find a branch" data-branch-filter>
                    </div>
                @endif

                @if ($branches->isEmpty())
                    <div class="branch-menu__empty">
                        <i class="ri-building-2-line"></i>
                        <span>No active branches yet.</span>
                        @can('branches.create')
                            <a href="{{ route('admin.branches.create') }}" class="btn btn-primary btn-sm mt-2"><i class="ri-add-line"></i> Add a branch</a>
                        @endcan
                    </div>
                @else
                    <form method="POST" action="{{ route('branch.switch') }}" class="branch-menu__list">
                        @csrf
                        @foreach ($branches as $b)
                            @php $isCurrent = $currentBranch && $currentBranch->id === $b->id; @endphp
                            <button type="submit" name="branch" value="{{ $b->uid }}" class="branch-item {{ $isCurrent ? 'is-current' : '' }}"
                                data-branch-item="{{ strtolower($b->name . ' ' . $b->code . ' ' . $b->city) }}" @if ($isCurrent) aria-current="true" @endif>
                                <span class="branch-item__code">{{ \Illuminate\Support\Str::limit($b->code, 6, '') }}</span>
                                <span class="branch-item__text">
                                    <strong>{{ $b->name }}</strong>
                                    <small>{{ $b->city ?: $b->code }}</small>
                                </span>
                                @if ($isCurrent)<i class="ri-check-line branch-item__check" aria-hidden="true"></i>@endif
                            </button>
                        @endforeach
                        <p class="branch-menu__none" hidden>No branch matches.</p>
                    </form>
                @endif

                @can('branches.view')
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item" href="{{ route('admin.branches.index') }}"><i class="ri-settings-3-line"></i> Manage branches</a>
                @endcan
            </div>
        </div>

        <div class="dropdown">
            <button type="button" class="app-user" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                @include('partials.avatar', ['user' => $me, 'class' => 'app-avatar'])
                <span class="app-user__text d-none d-md-flex">
                    <strong>{{ $me->name }}</strong>
                    <small>{{ '@' . $me->username }}</small>
                </span>
                <i class="ri-arrow-down-s-line d-none d-md-inline" aria-hidden="true"></i>
            </button>

            <div class="dropdown-menu dropdown-menu-end app-menu">
                <div class="app-menu__head">
                    @include('partials.avatar', ['user' => $me, 'class' => 'app-avatar app-avatar--lg'])
                    <div class="min-w-0">
                        <strong class="d-block text-truncate">{{ $me->name }}</strong>
                        <small class="d-block text-truncate text-muted">{{ $me->email }}</small>
                    </div>
                </div>
                <a class="dropdown-item" href="{{ route('account.profile') }}"><i class="ri-user-3-line"></i> Profile</a>
                <a class="dropdown-item" href="{{ route('account.security') }}"><i class="ri-shield-keyhole-line"></i> Password &amp; security</a>
                <a class="dropdown-item" href="{{ route('account.sessions') }}"><i class="ri-device-line"></i> Sessions</a>
                <a class="dropdown-item" href="{{ route('account.activity') }}"><i class="ri-history-line"></i> Activity log</a>
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item text-danger"><i class="ri-logout-box-r-line"></i> Sign out</button>
                </form>
            </div>
        </div>
    </div>
</header>
