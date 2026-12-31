<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('assets/images/favicon.png') }}" />
    <title>@yield('title', __('admin.backoffice.title')) - {{ config('app.name') }}</title>

    {{-- The page views are shared with the old admin, so they keep its libraries (Bootstrap, select2, DataTables…). --}}
    @include('admin.layouts.includes.styles')
    @yield('custom_style')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/lipis/flag-icons@6.6.6/css/flag-icons.min.css"/>
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ mix('css/backoffice.css') }}">
</head>
<body class="bo">
<a class="bo-skip" href="#bo-content">{{ __('admin.backoffice.skip_to_content') }}</a>

<div class="bo-shell">
    @include('backoffice.layouts.partials.sidebar')

    <div class="bo-main">
        @include('backoffice.layouts.partials.header')

        <main class="bo-content" id="bo-content" tabindex="-1">
            @if (session('success'))
                <div class="bo-flash bo-flash--success" role="status">{!! session('success') !!}</div>
            @endif
            @if (session('error'))
                <div class="bo-flash bo-flash--error" role="alert">{!! session('error') !!}</div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

@include('admin.layouts.includes.scripts')
<script>
    (function () {
        var body = document.body;
        document.querySelectorAll('[data-bo-nav-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var open = !body.classList.contains('bo-nav-open');
                body.classList.toggle('bo-nav-open', open);
                document.querySelectorAll('[data-bo-nav-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
            });
        });
    })();
</script>
</body>
</html>
