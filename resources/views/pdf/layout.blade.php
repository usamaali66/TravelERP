{{--
    Printed documents (invoice, receipt, salary slip, draft letter). The same page is used by the PDF renderer,
    which lays out with tables only, and by the browser when $screen is true.
--}}
@php($screen = $screen ?? false)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #0f1f3d; background: #fff; font-family: Helvetica, Arial, "DejaVu Sans", sans-serif; font-size: 11.5px; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; }
        p { margin: 0 0 8px; }
        .stripe { height: 9px; background: #2f6fed; }
        .stripe td { height: 9px; padding: 0; font-size: 0; line-height: 0; }
        .stripe .s1 { background: #1d479f; width: 34%; }
        .stripe .s2 { background: #2f6fed; width: 46%; }
        .stripe .s3 { background: #5ab4ff; width: 20%; }
        .sheet { padding: 24px 38px 0; }
        .top td { vertical-align: middle; }
        .top .logo { height: 112px; }
        .top .doc { text-align: right; }
        .doc .kind { font-size: 25px; font-weight: bold; letter-spacing: 1.5px; color: #1d479f; text-transform: uppercase; line-height: 1.1; }
        .doc .ref { margin-top: 3px; font-size: 12px; color: #5b6b86; }
        .doc .ref b { color: #0f1f3d; }
        .muted { color: #5b6b86; }
        .num { text-align: right; }
        .small { font-size: 10px; }
        .section { margin: 20px 0 8px; font-size: 12.5px; font-weight: bold; color: #1d479f; letter-spacing: .6px; text-transform: uppercase; }
        .box { background: #f2f7fe; border-radius: 10px; padding: 13px 16px; }
        .label { display: block; font-size: 9px; letter-spacing: .7px; text-transform: uppercase; color: #5b6b86; margin-bottom: 1px; }
        .gap { width: 14px; }
        .facts td { padding: 5px 8px 5px 0; font-size: 11.5px; }
        .grid { border: 1px solid #dbe7f7; }
        .grid th { background: #1d479f; color: #fff; font-size: 10px; letter-spacing: .5px; text-transform: uppercase; padding: 8px 10px; }
        .grid th.num { text-align: right; }
        .grid td { padding: 8px 10px; border-top: 1px solid #dbe7f7; }
        .grid tr.alt td { background: #f8fbff; }
        .grid tr.sum td { background: #e1ecff; font-weight: bold; }
        .pill { display: inline-block; padding: 2px 9px; border-radius: 9px; font-size: 9.5px; font-weight: bold; letter-spacing: .4px; text-transform: uppercase; background: #e1ecff; color: #1d479f; }
        .pill.ok { background: #e6f6ec; color: #0e6b32; }
        .pill.due { background: #fff4dd; color: #8a5300; }
        .hero { background: #1d479f; color: #fff; border-radius: 12px; }
        .hero td { padding: 15px 18px; }
        .hero .label { color: #b9d3ff; }
        .hero .big { font-size: 22px; font-weight: bold; line-height: 1.2; }
        .foot { margin-top: 26px; padding: 11px 38px 14px; border-top: 1px solid #dbe7f7; text-align: center; color: #5b6b86; font-size: 9.5px; }
        .foot b { color: #1d479f; }
        .keep { page-break-inside: avoid; }
        @if (! $screen)
            /* The stripe and the footer sit in the page margins and repeat on every page. */
            @page { margin: 34px 0 62px; }
            .stripe { position: fixed; top: -34px; left: 0; right: 0; }
            .foot { position: fixed; bottom: -62px; left: 0; right: 0; height: 40px; margin: 0; }
            .sheet { padding-top: 0; }
        @else
            @font-face { font-family: "Manrope"; src: url("{{ asset('assets/template/assets/manrope-latin-wght-normal-DHIcAJRg.woff2') }}") format("woff2"); font-weight: 200 800; }
            body { background: #e8f1fc; background: linear-gradient(160deg, #e8f1fc, #f7fbff 60%); font-family: "Manrope", Helvetica, Arial, sans-serif; font-size: 13px; padding: 22px 14px 40px; min-height: 100vh; }
            .paper { max-width: 880px; margin: 0 auto; background: #fff; border-radius: 18px; overflow: hidden; box-shadow: 0 18px 50px rgba(47, 111, 237, .16); }
            .bar { max-width: 880px; margin: 0 auto 14px; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; }
            .bar div { display: flex; gap: 8px; flex-wrap: wrap; }
            .bar a, .bar button { font: inherit; font-weight: 700; font-size: 13.5px; text-decoration: none; color: #1d479f; background: #fff; border: 1px solid #dbe7f7; border-radius: 999px; padding: 9px 18px; cursor: pointer; }
            .bar .main { color: #fff; background: #2f6fed; border-color: #2559c9; }
            .bar a:focus-visible, .bar button:focus-visible { outline: 3px solid #5ab4ff; outline-offset: 2px; }
            .sheet { padding: 28px 44px 0; }
            .facts td, .grid td { font-size: 13px; }
            .label { font-size: 10px; }
            .wide { overflow-x: auto; }
            @media (max-width: 640px) {
                .sheet { padding: 20px 16px 0; }
                .stack, .stack > tbody, .stack > tbody > tr, .stack > tbody > tr > td { display: block; width: 100% !important; }
                .stack .gap { height: 10px; }
                .top .doc { text-align: left; margin-top: 10px; }
                .wide .grid { min-width: 560px; }
            }
            @media print {
                @page { margin: 0; size: A4; }
                body { background: #fff; padding: 0; font-size: 11.5px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                .bar { display: none; }
                .paper { max-width: none; box-shadow: none; border-radius: 0; }
            }
        @endif
        @yield('styles')
    </style>
</head>
<body>
    @yield('toolbar')
    @if (! $screen)
        <table class="stripe" cellspacing="0" cellpadding="0"><tr><td class="s1">&nbsp;</td><td class="s2">&nbsp;</td><td class="s3">&nbsp;</td></tr></table>
        <div class="foot"><b>{{ \App\Support\Branding::name() }}</b>@foreach (\App\Support\Branding::contacts() as $contact) &nbsp;|&nbsp; {{ $contact }}@endforeach</div>
    @endif
    <div class="paper">
        @if ($screen)
            <table class="stripe" cellspacing="0" cellpadding="0"><tr><td class="s1">&nbsp;</td><td class="s2">&nbsp;</td><td class="s3">&nbsp;</td></tr></table>
        @endif
        <div class="sheet">
            <table class="top stack"><tr>
                <td><img class="logo" src="{{ \App\Support\Branding::logo() }}" alt="{{ \App\Support\Branding::name() }}"></td>
                <td class="doc"><div class="kind">@yield('kind')</div><div class="ref">@yield('ref')</div></td>
            </tr></table>
            @yield('content')
        </div>
        @if ($screen)
            <div class="foot"><b>{{ \App\Support\Branding::name() }}</b>@foreach (\App\Support\Branding::contacts() as $contact) &nbsp;|&nbsp; {{ $contact }}@endforeach</div>
        @endif
    </div>
</body>
</html>
