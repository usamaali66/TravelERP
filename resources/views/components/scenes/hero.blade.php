@props(['night' => false])
{{--
    Dashboard hero: a light airport scene that replaces the template's warehouse illustration.
    Terminal, control tower with blinking beacon, runway, swaying windsock, luggage cart and a plane
    that loops taxi → take off → climb along a dashed arc → fade → land again (14 s; faster on hover).
    Three cloud layers drift at different speeds. Pure SVG + CSS; pauses when off screen.
--}}
<div {{ $attributes->class(['scene', 'hero-airport']) }} role="img" aria-label="Animated airport scene">
    <svg viewBox="0 0 720 440" fill="none" preserveAspectRatio="xMidYMid meet">
        <defs>
            <linearGradient id="hero-sky" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="{{ $night ? '#c9dcfb' : '#e1ecff' }}"/>
                <stop offset="1" stop-color="#ffffff" stop-opacity="0"/>
            </linearGradient>
            <linearGradient id="hero-glass" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#cfe3ff"/>
                <stop offset="1" stop-color="#8fbcf7"/>
            </linearGradient>
            <linearGradient id="hero-ground" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#eef5ff"/>
                <stop offset="1" stop-color="#dbe7f7"/>
            </linearGradient>
            <radialGradient id="hero-glow" cx=".5" cy=".5" r=".5">
                <stop offset="0" stop-color="{{ $night ? '#dfe9ff' : '#ffffff' }}"/>
                <stop offset="1" stop-color="#ffffff" stop-opacity="0"/>
            </radialGradient>
        </defs>

        <rect x="30" y="20" width="660" height="330" rx="40" fill="url(#hero-sky)"/>

        {{-- Sun (or moon and stars at night) with a soft glow --}}
        <g class="sc-sun">
            <circle cx="560" cy="96" r="78" fill="url(#hero-glow)"/>
            @if ($night)
                <path class="sc-moon" d="M578 96a26 26 0 1 1-30-25.700 20 20 0 0 0 30 25.700z" fill="#fff" stroke="#b9d0fb" stroke-width="2"/>
            @else
                <circle cx="560" cy="96" r="24" fill="#fff" stroke="#cfe3ff" stroke-width="3"/>
            @endif
        </g>
        @if ($night)
            <g fill="#2f6fed">
                <circle class="sc-star" cx="120" cy="70" r="2"/><circle class="sc-star" cx="210" cy="48" r="1.500"/>
                <circle class="sc-star" cx="330" cy="76" r="2"/><circle class="sc-star" cx="430" cy="44" r="1.500"/>
                <circle class="sc-star" cx="640" cy="170" r="2"/><circle class="sc-star" cx="90" cy="160" r="1.500"/>
            </g>
        @endif

        {{-- Cloud layers (parallax: three speeds) --}}
        <g data-parallax="0.04">
            <g class="sc-cloud-c" opacity=".7">
                <path d="M60 150a16 16 0 0 1 15-22 21 21 0 0 1 40 4 13 13 0 0 1 5 25H66a8 8 0 0 1-6-7z" fill="#fff"/>
            </g>
        </g>
        <g data-parallax="0.07">
            <g class="sc-cloud-b">
                <path d="M40 104a19 19 0 0 1 18-26 25 25 0 0 1 47 5 15.500 15.500 0 0 1 6 30H47a9.500 9.500 0 0 1-7-9z" fill="#fff" stroke="#e1ecff" stroke-width="2"/>
            </g>
        </g>
        <g data-parallax="0.1">
            <g class="sc-cloud-a">
                <path d="M20 60a13 13 0 0 1 12-18 17 17 0 0 1 32 3.500 10.500 10.500 0 0 1 4 20.500H25a6.500 6.500 0 0 1-5-6z" fill="#fff" stroke="#e1ecff" stroke-width="2"/>
            </g>
        </g>

        {{-- Flight path: the dashed arc the plane climbs along --}}
        <path id="hero-arc" d="M150 322 C 260 322, 330 300, 420 220 S 600 60, 700 40" stroke="#5ab4ff" stroke-width="2.500" stroke-dasharray="3 9" stroke-linecap="round" opacity=".75"/>

        {{-- Ground --}}
        <path d="M30 330h660v40a40 40 0 0 1-40 40H70a40 40 0 0 1-40-40z" fill="url(#hero-ground)"/>

        {{-- Terminal --}}
        <g>
            <rect x="92" y="246" width="250" height="78" rx="14" fill="#fff" stroke="#dbe7f7" stroke-width="2"/>
            <path d="M92 262a16 16 0 0 1 16-16h218a16 16 0 0 1 16 16v6H92z" fill="#2f6fed"/>
            <g fill="url(#hero-glass)">
                <rect x="108" y="280" width="30" height="30" rx="5"/><rect x="146" y="280" width="30" height="30" rx="5"/>
                <rect x="184" y="280" width="30" height="30" rx="5"/><rect x="222" y="280" width="30" height="30" rx="5"/>
                <rect x="260" y="280" width="30" height="30" rx="5"/>
            </g>
            <rect x="300" y="286" width="26" height="38" rx="5" fill="#e1ecff" stroke="#b9d0fb" stroke-width="2"/>
            <text x="118" y="261" fill="#fff" font-size="10" font-weight="800" letter-spacing="2" font-family="inherit">DEPARTURES</text>
        </g>

        {{-- Control tower with a blinking beacon --}}
        <g>
            <path d="M388 324l8-118h28l8 118z" fill="#fff" stroke="#dbe7f7" stroke-width="2"/>
            <rect x="376" y="170" width="68" height="38" rx="10" fill="url(#hero-glass)" stroke="#fff" stroke-width="3"/>
            <path d="M372 170h76l-8-14h-60z" fill="#2f6fed"/>
            <rect x="406" y="136" width="8" height="22" rx="3" fill="#1d479f"/>
            <circle class="sc-beacon" cx="410" cy="132" r="7" fill="#e5484d"/>
            <circle cx="410" cy="132" r="3.500" fill="#fff" opacity=".8"/>
        </g>

        {{-- Windsock --}}
        <g>
            <rect x="586" y="262" width="4" height="62" rx="2" fill="#5b6b86"/>
            <g transform="translate(590 266)">
                <g class="sc-windsock">
                    <path d="M0-7h14v14H0z" fill="#e5484d"/><path d="M14-6h12v12H14z" fill="#fff" stroke="#f4c7c9"/>
                    <path d="M26-5h11v10H26z" fill="#e5484d"/><path d="M37-4h9l-2 4 2 4h-9z" fill="#fff" stroke="#f4c7c9"/>
                </g>
            </g>
        </g>

        {{-- Runway --}}
        <g>
            <rect x="60" y="336" width="600" height="46" rx="12" fill="#3b4d6e"/>
            <path d="M84 359h552" stroke="#fff" stroke-width="3" stroke-dasharray="26 18" stroke-linecap="round" opacity=".9"/>
            <g fill="#5ab4ff">
                <circle class="sc-beacon" cx="78" cy="341" r="2.500"/><circle class="sc-beacon" cx="78" cy="377" r="2.500"/>
                <circle class="sc-beacon" cx="642" cy="341" r="2.500"/><circle class="sc-beacon" cx="642" cy="377" r="2.500"/>
            </g>
        </g>

        {{-- Luggage cart --}}
        <g transform="translate(440 396)">
            <g class="sc-cart" style="--taxi: 120px">
                <rect x="0" y="-16" width="26" height="14" rx="4" fill="#2f6fed"/>
                <rect x="30" y="-12" width="20" height="10" rx="2" fill="#fff" stroke="#b9d0fb" stroke-width="2"/>
                <rect x="33" y="-22" width="14" height="10" rx="2" fill="#5ab4ff"/>
                <rect x="54" y="-12" width="20" height="10" rx="2" fill="#fff" stroke="#b9d0fb" stroke-width="2"/>
                <rect x="57" y="-20" width="12" height="8" rx="2" fill="#16a34a"/>
                <path d="M26-7h4M50-7h4" stroke="#5b6b86" stroke-width="2"/>
                <g fill="#0f1f3d"><circle cx="7" cy="0" r="3"/><circle cx="20" cy="0" r="3"/><circle cx="36" cy="0" r="3"/><circle cx="46" cy="0" r="3"/><circle cx="60" cy="0" r="3"/><circle cx="70" cy="0" r="3"/></g>
            </g>
        </g>

        {{-- The plane: taxi along the runway, take off, climb the arc, fade, come back --}}
        <g class="sc-plane" style="offset-path: path('M80 352 L 300 352 C 400 352, 440 300, 500 230 S 640 70, 730 30');">
            <g transform="translate(-34 -14)">
                <path d="M4 14c0-4 6-7 14-7h30c8 0 18 3 18 7s-10 7-18 7H18c-8 0-14-3-14-7z" fill="#fff" stroke="#2f6fed" stroke-width="2.500"/>
                <path d="M30 8 20-6h9l14 14z" fill="#2f6fed"/>
                <path d="M30 20 22 32h8l12-12z" fill="#2559c9"/>
                <path d="M8 9 2-1h7l7 9z" fill="#2f6fed"/>
                <path d="M52 11.500h6" stroke="#5ab4ff" stroke-width="3" stroke-linecap="round"/>
                <g fill="#5ab4ff"><circle cx="26" cy="14" r="1.600"/><circle cx="33" cy="14" r="1.600"/><circle cx="40" cy="14" r="1.600"/><circle cx="47" cy="14" r="1.600"/></g>
            </g>
        </g>
    </svg>
</div>
