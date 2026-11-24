{{-- Shared <head>: every stylesheet and script is served locally (no CDN). --}}
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#e8f1fc">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@hasSection('title')@yield('title') | @endif{{ setting('company_name', 'Your Flight Hub Ltd') }}</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/favicon.svg') }}">
<script>document.documentElement.classList.add('js-anim');</script>
<link rel="stylesheet" href="{{ asset_v('assets/template/assets/index-pOWtHxrr.css') }}">
<link rel="stylesheet" href="{{ asset_v('assets/app/theme.css') }}">
<link rel="stylesheet" href="{{ asset_v('assets/app/app.css') }}">
<link rel="stylesheet" href="{{ asset_v('assets/app/animations.css') }}">
