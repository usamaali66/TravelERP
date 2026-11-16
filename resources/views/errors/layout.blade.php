{{-- Shared shell for the custom error pages (no raw exception pages). Works without a database or a signed-in user. --}}
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#e8f1fc">
    <title>{{ $code }} · {{ $heading }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/favicon.svg') }}">
    <script>document.documentElement.classList.add('js-anim');</script>
    <link rel="stylesheet" href="{{ asset('assets/template/assets/index-pOWtHxrr.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app/animations.css') }}">
</head>
<body>
    <main class="error-page">
        <section class="glass-card error-card" data-anim="zoom-in">
            <x-scenes.error :code="$code" />
            <div class="error-code">{{ $code }}</div>
            <h1>{{ $heading }}</h1>
            <p>{{ $text }}</p>
            <div class="confirm-actions">
                @if ($code === 419)
                    <a class="primary-button" href="{{ url()->previous() }}"><span>Reload the page</span></a>
                @elseif ($code === 503)
                    <a class="primary-button" href="{{ url('/') }}"><span>Try again</span></a>
                @else
                    <a class="primary-button" href="{{ url('/') }}"><span>Back to the dashboard</span></a>
                @endif
            </div>
        </section>
    </main>
    <script src="{{ asset('assets/app/animations.js') }}"></script>
</body>
</html>
