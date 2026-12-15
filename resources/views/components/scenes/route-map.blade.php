@props(['from' => null, 'to' => null, 'routes' => []])
{{--
    Simplified world map with pulsing city pins, dashed route arcs that draw themselves and a small
    plane travelling along each arc. With from/to it shows one labelled route (booking detail);
    with :routes (list of labels) it shows up to five routes from a common hub (dashboard "Top destinations").
--}}
@php
    $slots = [[452, 86], [540, 150], [150, 96], [300, 190], [560, 70]];
    $hub = [330, 88];
    $labels = $from !== null ? [$to ?? ''] : array_slice(array_values($routes), 0, 5);
@endphp
<div {{ $attributes->class(['scene', 'route-scene']) }} role="img" aria-label="{{ $from ? 'Route '.$from.' to '.$to : 'Route map of top destinations' }}">
    <svg viewBox="0 0 660 240" fill="none" preserveAspectRatio="xMidYMid meet">
        {{-- Continents as soft dotted land masses --}}
        <g fill="#e1ecff">
            <path d="M54 62c24-22 76-30 112-18s40 34 22 52-34 20-40 44-30 30-48 12-18-40-34-54-22-26-12-36z"/>
            <path d="M178 150c18-8 44 0 50 20s-6 50-24 56-30-14-34-36-4-34 8-40z"/>
            <path d="M286 52c30-18 84-20 110-4s14 34-10 42-30 26-58 22-52-12-56-30 2-22 14-30z"/>
            <path d="M306 124c26-10 62 0 70 26s-10 62-36 66-40-24-46-50-6-36 12-42z"/>
            <path d="M408 44c44-22 132-22 176 2s40 54 4 68-70 2-98 20-66 2-82-26-22-52 0-64z"/>
            <path d="M520 168c20-10 54-6 64 12s-8 38-34 40-42-12-44-28 2-18 14-24z"/>
        </g>
        <g stroke="#fff" stroke-width="1.500" opacity=".9">
            <path d="M30 120h600M30 70h600M30 170h600" stroke-dasharray="2 8"/>
        </g>

        @foreach ($labels as $i => $label)
            @php
                [$x, $y] = $slots[$i % count($slots)];
                $cx = ($hub[0] + $x) / 2;
                $cy = min($hub[1], $y) - 46 - $i * 4;
                $d = "M{$hub[0]} {$hub[1]} Q {$cx} {$cy} {$x} {$y}";
            @endphp
            <path data-draw d="{{ $d }}" stroke="#2f6fed" stroke-width="2" stroke-dasharray="5 7" stroke-linecap="round" style="--anim-step: {{ $i * 3 }}"/>
            <g class="sc-route-plane" style="--flight: {{ 6 + $i }}s; animation-delay: -{{ $i * 1.3 }}s; offset-path: path('{{ $d }}');">
                <path d="M-7 -4 8 0 -7 4 -4 0z" fill="#2f6fed"/>
            </g>
            <circle class="sc-pin-ring" cx="{{ $x }}" cy="{{ $y }}" r="6" fill="#5ab4ff" opacity=".5" style="animation-delay: -{{ $i * 0.5 }}s"/>
            <circle cx="{{ $x }}" cy="{{ $y }}" r="5" fill="#2f6fed" stroke="#fff" stroke-width="2"/>
            <text x="{{ $x > 480 ? $x - 10 : $x + 10 }}" y="{{ $y + 4 }}" text-anchor="{{ $x > 480 ? 'end' : 'start' }}" fill="#0f1f3d" font-size="11" font-weight="700" font-family="inherit">{{ \Illuminate\Support\Str::limit($label, 20) }}</text>
        @endforeach

        <circle class="sc-pin-ring" cx="{{ $hub[0] }}" cy="{{ $hub[1] }}" r="7" fill="#2f6fed" opacity=".4"/>
        <circle cx="{{ $hub[0] }}" cy="{{ $hub[1] }}" r="6" fill="#1d479f" stroke="#fff" stroke-width="2"/>
        @if ($from)
            <text x="{{ $hub[0] - 10 }}" y="{{ $hub[1] + 22 }}" text-anchor="end" fill="#0f1f3d" font-size="11" font-weight="700" font-family="inherit">{{ \Illuminate\Support\Str::limit($from, 16) }}</text>
        @endif
    </svg>
</div>
