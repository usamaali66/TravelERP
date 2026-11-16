<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    @include('partials.head')
</head>
<body @class(['anim-off' => ! \App\Support\Settings::bool('animations_enabled', true)])>
    <x-anim.route-bar />

    <main class="auth-page">
        <x-scenes.login />
        @yield('content')
    </main>

    <x-flash :quiet="true" />

    <script src="{{ asset_v('assets/app/animations.js') }}"></script>
    <script src="{{ asset_v('assets/app/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
