{{--
    Login background: full sky gradient, drifting clouds, a plane flying a curved dashed path with a
    fading contour trail, a slowly rotating globe with route arcs, and twinkling dots.
--}}
<div {{ $attributes->class(['scene', 'auth-scene']) }} aria-hidden="true">
    <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" fill="none">
        <defs>
            <linearGradient id="login-sky" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#cfe3ff"/>
                <stop offset=".55" stop-color="#e8f1fc"/>
                <stop offset="1" stop-color="#f7fbff"/>
            </linearGradient>
            <radialGradient id="login-globe" cx=".35" cy=".3" r=".8">
                <stop offset="0" stop-color="#ffffff"/>
                <stop offset="1" stop-color="#b9d0fb"/>
            </radialGradient>
            <linearGradient id="login-trail" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#2f6fed" stop-opacity="0"/>
                <stop offset="1" stop-color="#2f6fed" stop-opacity=".55"/>
            </linearGradient>
            <clipPath id="login-globe-clip"><circle cx="1190" cy="700" r="230"/></clipPath>
        </defs>

        <rect width="1440" height="900" fill="url(#login-sky)"/>

        {{-- Twinkling dots --}}
        <g fill="#2f6fed">
            <circle class="sc-star" cx="140" cy="120" r="3"/><circle class="sc-star" cx="320" cy="70" r="2"/>
            <circle class="sc-star" cx="520" cy="150" r="2.500"/><circle class="sc-star" cx="760" cy="60" r="2"/>
            <circle class="sc-star" cx="980" cy="130" r="3"/><circle class="sc-star" cx="1260" cy="90" r="2"/>
            <circle class="sc-star" cx="1370" cy="260" r="2.500"/><circle class="sc-star" cx="80" cy="420" r="2"/>
            <circle class="sc-star" cx="240" cy="620" r="2.500"/><circle class="sc-star" cx="640" cy="790" r="2"/>
        </g>

        {{-- Rotating globe with route arcs --}}
        <g>
            <circle cx="1190" cy="700" r="230" fill="url(#login-globe)" stroke="#fff" stroke-width="6"/>
            <g clip-path="url(#login-globe-clip)" opacity=".55">
                <g class="sc-globe-map" style="transform-box: view-box">
                    <g fill="#5ab4ff">
                        <path d="M980 560c40-30 110-34 150-8s30 70-10 92-110 26-148-4-32-50 8-80z"/>
                        <path d="M1150 720c34-18 84-12 104 14s4 66-36 80-88-2-100-34 0-44 32-60z"/>
                        <path d="M1280 560c26-14 66-8 80 16s-6 54-40 60-62-10-66-36 4-28 26-40z"/>
                        <path d="M1440 560c40-30 110-34 150-8s30 70-10 92-110 26-148-4-32-50 8-80z"/>
                        <path d="M1610 720c34-18 84-12 104 14s4 66-36 80-88-2-100-34 0-44 32-60z"/>
                        <path d="M1740 560c26-14 66-8 80 16s-6 54-40 60-62-10-66-36 4-28 26-40z"/>
                    </g>
                </g>
            </g>
            <g stroke="#fff" stroke-width="2" opacity=".7">
                <ellipse cx="1190" cy="700" rx="230" ry="78"/><ellipse cx="1190" cy="700" rx="230" ry="160"/>
                <ellipse cx="1190" cy="700" rx="92" ry="230"/><path d="M1190 470v460M960 700h460"/>
            </g>
            <path data-draw d="M1040 640C1100 560 1250 560 1320 650" stroke="#2f6fed" stroke-width="3" stroke-dasharray="6 10" stroke-linecap="round"/>
            <g>
                <circle class="sc-pin-ring" cx="1040" cy="640" r="8" fill="#2f6fed" opacity=".4"/><circle cx="1040" cy="640" r="6" fill="#2f6fed"/>
                <circle class="sc-pin-ring" cx="1320" cy="650" r="8" fill="#2f6fed" opacity=".4"/><circle cx="1320" cy="650" r="6" fill="#2f6fed"/>
            </g>
        </g>

        {{-- Clouds --}}
        <g class="sc-cloud-c" opacity=".8"><path d="M60 250a38 38 0 0 1 36-52 50 50 0 0 1 94 10 31 31 0 0 1 12 60H74a19 19 0 0 1-14-18z" fill="#fff"/></g>
        <g class="sc-cloud-b"><path d="M0 520a46 46 0 0 1 44-62 60 60 0 0 1 114 12 37 37 0 0 1 14 72H17a23 23 0 0 1-17-22z" fill="#fff" opacity=".9"/></g>
        <g class="sc-cloud-a"><path d="M40 760a30 30 0 0 1 28-41 40 40 0 0 1 76 8 25 25 0 0 1 9 48H51a15 15 0 0 1-11-15z" fill="#fff"/></g>
        <g class="sc-cloud-b" style="animation-delay: -55s"><path d="M0 130a26 26 0 0 1 24-35 34 34 0 0 1 64 7 21 21 0 0 1 8 41H10a13 13 0 0 1-10-13z" fill="#fff" opacity=".85"/></g>

        {{-- Curved dashed path and the plane with its fading trail --}}
        <path id="login-path" d="M-60 640 C 240 520, 420 200, 760 250 S 1220 420, 1520 120" stroke="#5ab4ff" stroke-width="3" stroke-dasharray="4 12" stroke-linecap="round" opacity=".7"/>
        <g class="sc-plane" style="--flight: 18s; offset-path: path('M-60 640 C 240 520, 420 200, 760 250 S 1220 420, 1520 120');">
            <path d="M-150 0H-10" stroke="url(#login-trail)" stroke-width="5" stroke-linecap="round"/>
            <g transform="translate(-40 -17) scale(1.200)">
                <path d="M4 14c0-4 6-7 14-7h30c8 0 18 3 18 7s-10 7-18 7H18c-8 0-14-3-14-7z" fill="#fff" stroke="#2f6fed" stroke-width="2.500"/>
                <path d="M30 8 20-6h9l14 14z" fill="#2f6fed"/><path d="M30 20 22 32h8l12-12z" fill="#2559c9"/>
                <path d="M8 9 2-1h7l7 9z" fill="#2f6fed"/>
                <g fill="#5ab4ff"><circle cx="26" cy="14" r="1.600"/><circle cx="33" cy="14" r="1.600"/><circle cx="40" cy="14" r="1.600"/><circle cx="47" cy="14" r="1.600"/></g>
            </g>
        </g>
    </svg>
</div>
