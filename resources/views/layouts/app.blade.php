<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · Zwork Billing</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon.svg') }}">
    <meta name="theme-color" content="#121214">
    <script>
        document.documentElement.classList.add('js');
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/remixicon.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/theme.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/notify.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/app.css') }}?v=59" rel="stylesheet">
    <link href="{{ asset('assets/libs/select2/select2.min.css') }}?v=4.2.0" rel="stylesheet">
    <link href="{{ asset('assets/css/select.css') }}?v=3" rel="stylesheet">
    @stack('styles')
</head>

<body class="app-body">
    <a href="#main" class="app-skip">Skip to content</a>

    <div class="app-shell">
        @include('layouts.app.sidebar')

        <div class="app-main">
            @include('layouts.app.topbar')

            <main id="main" class="app-content" tabindex="-1">
                @hasSection('header')
                    @yield('header')
                @else
                    <header class="page-head">
                        <div>
                            <h1 class="page-title">@yield('title')</h1>
                            @hasSection('subtitle')
                                <p class="page-subtitle">@yield('subtitle')</p>
                            @endif
                        </div>
                        @yield('actions')
                    </header>
                @endif

                @if (request()->routeIs('account.*'))
                    @include('layouts.app.settings-tabs')
                @endif

                @yield('content')
            </main>

            <footer class="app-footer">
                <span>&copy; {{ date('Y') }} Zwork Technology</span>
                <span class="text-muted">Protected by two-factor authentication</span>
            </footer>
        </div>
    </div>

    <div class="app-backdrop" data-sidebar-close></div>

    @include('partials.notify')
    @include('partials.confirm')

    <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/notify.js') }}?v=1" defer></script>
    <script src="{{ asset('assets/js/app.js') }}?v=16" defer></script>
    <script src="{{ asset('assets/js/invoice-download.js') }}?v=5" defer></script>
    {{-- Every <select class="form-select"> becomes a searchable dropdown; see select.js. Before the page's own scripts. --}}
    <script src="{{ asset('assets/libs/jquery/jquery.min.js') }}?v=3.7.1" defer></script>
    <script src="{{ asset('assets/libs/select2/select2.min.js') }}?v=4.2.0" defer></script>
    <script src="{{ asset('assets/js/select.js') }}?v=5" defer></script>
    @stack('scripts')
</body>

</html>
