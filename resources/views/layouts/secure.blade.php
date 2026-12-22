<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>@yield('title', 'Sign in') · Zwork Billing</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon.svg') }}">
    <meta name="theme-color" content="#121214">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/remixicon.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/theme.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/notify.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/auth.css') }}?v=15" rel="stylesheet">
    <script>document.documentElement.classList.add('js');</script>
</head>

<body class="secure-body">
    <div class="secure-shell">
        <main class="secure-main">
            <a href="{{ route('login') }}" class="secure-logo" aria-label="Zwork Technology Billing">
                <img src="{{ asset('assets/images/logo-light.png') }}" alt="">
                <span>Billing</span>
            </a>

            <div class="secure-intro">
                @yield('intro')
            </div>

            <div class="secure-side">
                <div class="secure-card">
                    @yield('content')
                </div>
                <p class="secure-help">Trouble signing in? Contact your administrator.</p>
            </div>
        </main>

        <footer class="secure-foot">&copy; {{ date('Y') }} Zwork Technology. All rights reserved.</footer>
    </div>

    @include('partials.notify')

    <script src="{{ asset('assets/js/notify.js') }}?v=1" defer></script>
    <script src="{{ asset('assets/js/auth.js') }}?v=6" defer></script>
</body>

</html>
