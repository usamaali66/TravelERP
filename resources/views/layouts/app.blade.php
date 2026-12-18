<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    @include('partials.head')
    @if (Route::has('sales.bookings.badge') && $shellUser->canDo('booking'))
        <meta name="yf-badge-url" content="{{ route('sales.bookings.badge') }}">
    @endif
    <meta name="yf-feed-url" content="{{ route('notifications.feed') }}">
    @if ($shellUser->isCreator())
        <meta name="yf-priority-poll" content="20">
        <meta name="yf-alert-icon" content="{{ route('brand.logo') }}">
    @endif
    @stack('head')
</head>
<body @class(['anim-off' => $shellAnimOff])>
    <a class="skip-link" href="#main-content">Skip to content</a>
    <x-anim.route-bar />

    <div id="app">
        <div class="app-shell">
            @include('partials.sidebar')
            <button type="button" class="sidebar-scrim" data-action="close-sidebar" aria-label="Close menu"></button>

            <div class="workspace">
                @include('partials.topbar')

                <main id="main-content" class="page-fade">
                    @yield('content')

                    <footer class="page-footer no-print">
                        <span>{{ $shellCompany }} · staff portal</span>
                        <span>Times shown in {{ $companyTimezone ?? company_tz() }}</span>
                    </footer>
                </main>
            </div>
        </div>
    </div>

    <x-flash />

    <script src="{{ asset('assets/template/assets/veylix.js') }}"></script>
    <script src="{{ asset_v('assets/app/animations.js') }}"></script>
    <script src="{{ asset_v('assets/app/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
