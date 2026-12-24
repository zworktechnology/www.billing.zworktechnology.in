{{-- For people who are not signed in, and for server problems: needs no database. --}}
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Zwork Billing</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/images/favicon.svg') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/remixicon.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/theme.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/app.css') }}?v=59" rel="stylesheet">
</head>

<body class="app-body oops-page">
    <main>@yield('header')</main>
    <footer>&copy; {{ date('Y') }} Zwork Technology</footer>
</body>

</html>
