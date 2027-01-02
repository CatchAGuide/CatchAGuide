@php
    // Opened inside the desktop form modal (?bo_modal=1): the page without sidebar and header.
    $framed = request()->boolean('bo_modal');
@endphp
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
<body class="bo {{ $framed ? 'bo-framed' : '' }}">
@unless($framed)
<a class="bo-skip" href="#bo-content">{{ __('admin.backoffice.skip_to_content') }}</a>
@endunless

<div class="bo-shell">
    @unless($framed)
        @include('backoffice.layouts.partials.sidebar')
    @endunless

    <div class="bo-main">
        @unless($framed)
            @include('backoffice.layouts.partials.header')
        @endunless

        <main class="bo-content" id="bo-content" tabindex="-1">
            @if (session('info'))
                <div class="bo-flash bo-flash--info" role="status">{{ session('info') }}</div>
            @endif
            @if (session('success'))
                <div class="bo-flash bo-flash--success" role="status">{!! session('success') !!}</div>
            @endif
            {{-- Some controllers flash 'message'; shown here unless the page prints it itself. --}}
            @if (is_string(session('message')) && ! str_contains($__env->yieldContent('content'), e(session('message'))))
                <div class="bo-flash bo-flash--success" role="status">{{ session('message') }}</div>
            @endif
            @if (session('error'))
                <div class="bo-flash bo-flash--error" role="alert">{!! session('error') !!}</div>
            @endif
            {{-- CRM and sales messages: shown here unless the page prints them itself (the sales list and texts do, in both shells). --}}
            @foreach (['crm_notice' => 'success', 'sales_notice' => 'success', 'crm_error' => 'error', 'sales_error' => 'error'] as $flashKey => $flashType)
                @if (is_string(session($flashKey)) && ! str_contains($__env->yieldContent('content'), e(session($flashKey))))
                    <div class="bo-flash bo-flash--{{ $flashType }}" role="{{ $flashType === 'error' ? 'alert' : 'status' }}">{{ session($flashKey) }}</div>
                @endif
            @endforeach
            {{-- Many old pages don't print validation errors: list the ones the page itself doesn't show, so a form never fails silently. --}}
            @php($unshownErrors = $errors->any() ? array_values(array_filter(array_unique($errors->all()), fn (string $message) => ! str_contains($__env->yieldContent('content'), e($message)))) : [])
            @if ($unshownErrors !== [])
                <div class="bo-flash bo-flash--error bo-flash--errors" role="alert">
                    <strong>{{ __('admin.backoffice.form_not_saved') }}</strong>
                    <ul>
                        @foreach ($unshownErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

@include('admin.layouts.includes.scripts')
@unless($framed)
    @include('backoffice.layouts.partials.form-modal')
@endunless
@include('backoffice.layouts.partials.form-modal-script')
@include('backoffice.layouts.partials.table-tools-script')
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

        var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Sidebar groups open and close with a height animation instead of jumping.
        document.querySelectorAll('details[data-bo-collapse]').forEach(function (details) {
            var summary = details.querySelector('summary');
            var panel = summary && summary.nextElementSibling;
            if (!panel || still) { return; }
            summary.addEventListener('click', function (event) {
                event.preventDefault();
                if (details.dataset.boAnimating) { return; }
                details.dataset.boAnimating = '1';
                var opening = !details.open;
                if (opening) { details.open = true; }
                var full = panel.scrollHeight;
                var animation = panel.animate(
                    [{ height: (opening ? 0 : full) + 'px', opacity: opening ? 0 : 1 }, { height: (opening ? full : 0) + 'px', opacity: opening ? 1 : 0 }],
                    { duration: 220, easing: 'cubic-bezier(.2, .8, .2, 1)' }
                );
                animation.onfinish = function () {
                    if (!opening) { details.open = false; }
                    delete details.dataset.boAnimating;
                };
            });
        });

        // The current page's menu entry is in view, however long the menu is.
        var current = document.querySelector('.bo-nav [aria-current="page"]');
        if (current) { current.scrollIntoView({ block: 'nearest' }); }

        // A submitted form's button shows a spinner and can't be pressed twice. Only for forms that
        // load a new page (POST or GET in the same tab); the state is cleared when the page is shown again.
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (event.defaultPrevented || form.target === '_blank' || form.hasAttribute('wire:submit') || form.hasAttribute('wire:submit.prevent')) { return; }
            // Downloads (exports, PDFs) don't load a new page, so the spinner would never clear.
            if (/export|download|csv|pdf/i.test(form.getAttribute('action') || '')) { return; }
            var button = event.submitter || form.querySelector('button:not([type=button]), [type=submit]');
            if (button && button.closest('.bo-content, .bo-header')) {
                window.setTimeout(function () { button.classList.add('is-busy'); button.setAttribute('aria-busy', 'true'); }, 0);
                window.setTimeout(function () { button.classList.remove('is-busy'); button.removeAttribute('aria-busy'); }, 8000);
            }
        });
        window.addEventListener('pageshow', function () {
            document.querySelectorAll('.is-busy').forEach(function (button) { button.classList.remove('is-busy'); button.removeAttribute('aria-busy'); });
        });
    })();
</script>
</body>
</html>
