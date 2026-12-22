@php
    $tabs = [
        ['route' => 'account.profile', 'icon' => 'ri-user-3-line', 'label' => 'Profile'],
        ['route' => 'account.security', 'icon' => 'ri-lock-password-line', 'label' => 'Password & security'],
        ['route' => 'account.sessions', 'icon' => 'ri-device-line', 'label' => 'Sessions'],
        ['route' => 'account.activity', 'icon' => 'ri-history-line', 'label' => 'Activity log'],
    ];
@endphp

<nav class="settings-tabs" aria-label="Settings">
    @foreach ($tabs as $tab)
        @php $active = request()->routeIs($tab['route']); @endphp
        <a href="{{ route($tab['route']) }}" class="{{ $active ? 'is-active' : '' }}" @if ($active) aria-current="page" @endif>
            <i class="{{ $tab['icon'] }}" aria-hidden="true"></i> {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
