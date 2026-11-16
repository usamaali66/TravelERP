@props(['label', 'value', 'icon' => 'chart', 'tone' => 'primary', 'hint' => null, 'href' => null, 'count' => true, 'decimals' => 0, 'prefix' => '', 'suffix' => ''])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} {{ $attributes->class(['order-summary-card', 'stat-card']) }} @if ($href) href="{{ $href }}" @endif>
    <span class="icon-tile tile-{{ $tone }}"><x-icon :name="$icon" /></span>
    <div>
        <small>{{ $label }}</small>
        @if ($count && is_numeric($value))
            <strong data-count-to="{{ $value }}" data-decimals="{{ $decimals }}" data-prefix="{{ $prefix }}" data-suffix="{{ $suffix }}">{{ $prefix }}{{ number_format((float) $value, (int) $decimals) }}{{ $suffix }}</strong>
        @else
            <strong>{{ $value }}</strong>
        @endif
        @if ($hint)
            <em>{{ $hint }}</em>
        @endif
    </div>
</{{ $tag }}>
