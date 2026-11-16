@props(['title' => null, 'subtitle' => null, 'flush' => false, 'anim' => 'fade-up'])
<section {{ $attributes->class(['glass-card', 'card-flush' => $flush]) }} @if ($anim) data-anim="{{ $anim }}" @endif>
    @if ($title || isset($actions))
        <div class="card-heading">
            <div>
                @if ($title)
                    <h2>{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="card-sub">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="row">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    {{ $slot }}
</section>
