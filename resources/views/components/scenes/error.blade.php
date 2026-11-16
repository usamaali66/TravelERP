@props(['code' => 404])
{{--
    Error-page travel scenes.
    404: a plane lost among clouds, looking around. 403: a closed boarding gate with a swinging "No boarding" sign.
    500: a plane through turbulence. 419: an expired ticket fluttering. 503: a runway with a maintenance cone and flashing light.
--}}
<div {{ $attributes->class(['scene']) }} aria-hidden="true">
    <svg viewBox="0 0 360 220" fill="none">
        <ellipse cx="180" cy="200" rx="120" ry="10" fill="#2f6fed" opacity=".08"/>

        @if ((int) $code === 403)
            <rect x="96" y="58" width="168" height="136" rx="12" fill="#fff" stroke="#dbe7f7" stroke-width="3"/>
            <rect x="96" y="58" width="168" height="30" rx="12" fill="#2f6fed"/>
            <text x="180" y="78" text-anchor="middle" fill="#fff" font-size="12" font-weight="800" letter-spacing="2" font-family="inherit">GATE A12</text>
            <rect x="118" y="104" width="124" height="90" rx="6" fill="#e1ecff" stroke="#b9d0fb" stroke-width="2"/>
            <path d="M180 104v90" stroke="#b9d0fb" stroke-width="2"/>
            <path d="M104 150h152" stroke="#e5484d" stroke-width="6" stroke-linecap="round"/>
            <g transform="translate(180 24)">
                <g class="sc-sign">
                    <path d="M-34 0 0 12 34 0" stroke="#5b6b86" stroke-width="2"/>
                    <rect x="-52" y="12" width="104" height="30" rx="8" fill="#fdeaea" stroke="#e5484d" stroke-width="2"/>
                    <text x="0" y="32" text-anchor="middle" fill="#b3262b" font-size="12" font-weight="800" font-family="inherit">NO BOARDING</text>
                </g>
            </g>
        @elseif ((int) $code === 500)
            <g class="sc-cloud-a" style="animation-duration: 16s"><path d="M10 60a15 15 0 0 1 14-20 20 20 0 0 1 38 4 12 12 0 0 1 5 24H16a7 7 0 0 1-6-8z" fill="#fff" stroke="#dbe7f7" stroke-width="2"/></g>
            <g class="sc-cloud-b" style="animation-duration: 22s"><path d="M0 150a15 15 0 0 1 14-20 20 20 0 0 1 38 4 12 12 0 0 1 5 24H6a7 7 0 0 1-6-8z" fill="#fff" stroke="#dbe7f7" stroke-width="2"/></g>
            <g stroke="#5ab4ff" stroke-width="3" stroke-linecap="round" opacity=".7">
                <path d="M60 96h44M40 116h60M70 136h36"/>
            </g>
            <g transform="translate(140 84)">
                <g class="sc-turbulence">
                    <path d="M4 32c0-9 14-16 32-16h68c18 0 40 7 40 16s-22 16-40 16H36c-18 0-32-7-32-16z" fill="#fff" stroke="#2f6fed" stroke-width="4"/>
                    <path d="M66 18 44-14h20l32 32z" fill="#2f6fed"/><path d="M66 46 48 74h18l28-28z" fill="#2559c9"/>
                    <path d="M16 20 4-4h16l16 20z" fill="#2f6fed"/>
                    <g fill="#5ab4ff"><circle cx="58" cy="32" r="3.500"/><circle cx="74" cy="32" r="3.500"/><circle cx="90" cy="32" r="3.500"/><circle cx="106" cy="32" r="3.500"/></g>
                </g>
            </g>
            <path d="M286 40l-10 22h12l-8 22" stroke="#5ab4ff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" class="sc-flash"/>
        @elseif ((int) $code === 419)
            <g transform="translate(180 104)">
                <g class="sc-ticket">
                    <path d="M-96-44h192a8 8 0 0 1 8 8v20a16 16 0 0 0 0 32v20a8 8 0 0 1-8 8H-96a8 8 0 0 1-8-8V16a16 16 0 0 0 0-32v-20a8 8 0 0 1 8-8z" fill="#fff" stroke="#b9d0fb" stroke-width="3"/>
                    <path d="M44-44v88" stroke="#b9d0fb" stroke-width="2" stroke-dasharray="5 6"/>
                    <path d="M-80-18h70M-80 0h100M-80 18h54" stroke="#e1ecff" stroke-width="8" stroke-linecap="round"/>
                    <rect x="58" y="-24" width="30" height="48" rx="4" fill="#e1ecff"/>
                    <g transform="rotate(-12)">
                        <rect x="-62" y="-16" width="124" height="32" rx="6" fill="#fdeaea" stroke="#e5484d" stroke-width="3"/>
                        <text x="0" y="6" text-anchor="middle" fill="#b3262b" font-size="16" font-weight="800" letter-spacing="3" font-family="inherit">EXPIRED</text>
                    </g>
                </g>
            </g>
        @elseif ((int) $code === 503)
            <path d="M40 150h280l24 48H16z" fill="#3b4d6e"/>
            <path d="M180 156v36" stroke="#fff" stroke-width="5" stroke-dasharray="10 8"/>
            <path d="M152 150 180 64l28 86z" fill="#2f6fed"/>
            <path d="M165 110h30M159 130h42" stroke="#fff" stroke-width="7"/>
            <rect x="142" y="148" width="76" height="10" rx="4" fill="#1d479f"/>
            <circle class="sc-flash" cx="180" cy="52" r="12" fill="#f59e0b"/>
            <circle cx="180" cy="52" r="6" fill="#fff" opacity=".85"/>
            <rect x="250" y="96" width="70" height="30" rx="8" fill="#fff4dd" stroke="#f59e0b" stroke-width="2"/>
            <text x="285" y="116" text-anchor="middle" fill="#8a5300" font-size="10" font-weight="800" font-family="inherit">MAINTENANCE</text>
            <path d="M285 126v24" stroke="#5b6b86" stroke-width="3"/>
        @else
            <g class="sc-cloud-b" style="animation-duration: 40s"><path d="M0 60a17 17 0 0 1 16-23 22 22 0 0 1 42 4.500 13.500 13.500 0 0 1 5 26.500H6a8 8 0 0 1-6-8z" fill="#fff" stroke="#dbe7f7" stroke-width="2"/></g>
            <g class="sc-cloud-a" style="animation-duration: 30s"><path d="M0 150a17 17 0 0 1 16-23 22 22 0 0 1 42 4.500 13.500 13.500 0 0 1 5 26.500H6a8 8 0 0 1-6-8z" fill="#fff" stroke="#dbe7f7" stroke-width="2"/></g>
            <path d="M80 150c20-60 70-80 110-60s60 10 90-30" stroke="#5ab4ff" stroke-width="3" stroke-dasharray="4 9" stroke-linecap="round"/>
            <g transform="translate(190 96)">
                <g class="sc-lost">
                    <path d="M-52 0c0-7 10-12 24-12h50c14 0 30 5 30 12s-16 12-30 12h-50c-14 0-24-5-24-12z" fill="#fff" stroke="#2f6fed" stroke-width="3.500"/>
                    <path d="M-6-10-22-34h15l24 24z" fill="#2f6fed"/><path d="M-6 10-20 32h14l21-22z" fill="#2559c9"/>
                    <path d="M-44-9-52-26h12l12 15z" fill="#2f6fed"/>
                    <g fill="#5ab4ff"><circle cx="-12" cy="0" r="2.600"/><circle cx="0" cy="0" r="2.600"/><circle cx="12" cy="0" r="2.600"/><circle cx="24" cy="0" r="2.600"/></g>
                </g>
            </g>
            <text x="268" y="62" fill="#2f6fed" font-size="34" font-weight="800" font-family="inherit" class="sc-star">?</text>
        @endif
    </svg>
</div>
