{{-- The menu itself is in App\Support\Navigation. Always open on a computer; on a phone it slides in. --}}
@php $settings = request()->routeIs('account.*'); @endphp
<aside class="app-sidebar" id="app-sidebar">
    <div class="app-brand">
        <a href="{{ route('home') }}" class="app-brand__link" aria-label="Zwork Billing home">
            <img src="{{ asset('assets/images/logo-light.png') }}" alt="" class="app-brand__logo">
            <span>Billing</span>
        </a>
        <button type="button" class="app-icon-btn d-lg-none" data-sidebar-close aria-label="Close menu">
            <i class="ri-close-line"></i>
        </button>
    </div>

    <nav class="app-nav" aria-label="Main navigation">
        @foreach (\App\Support\Navigation::sections() as $section)
            @if ($section['name']) <h2 class="app-nav__group" id="nav-{{ $loop->index }}">{{ $section['name'] }}</h2> @endif
            <ul class="app-nav__list" @if ($section['name']) aria-labelledby="nav-{{ $loop->index }}" @endif>
                @foreach ($section['items'] as $item)
                    <li>
                        <a href="{{ $item['url'] }}" class="app-nav__link {{ $item['active'] ? 'is-active' : '' }}" @if ($item['active']) aria-current="page" @endif>
                            <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                            <span>{{ $item['label'] }}</span>
                            @if ($item['count']) <span class="app-nav__count" title="To bill now">{{ $item['count'] }}<span class="visually-hidden"> to bill now</span></span> @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>

    <div class="app-sidebar__foot">
        <a href="{{ route('account.profile') }}" class="app-nav__link {{ $settings ? 'is-active' : '' }}" @if ($settings) aria-current="page" @endif>
            <i class="ri-settings-3-{{ $settings ? 'fill' : 'line' }}" aria-hidden="true"></i>
            <span>Settings</span>
        </a>
    </div>
</aside>
