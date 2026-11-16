@props(['variant' => 'primary', 'href' => null, 'icon' => null, 'type' => 'button', 'small' => false])
{{-- variant: primary | secondary | danger. With href it renders a link. Submit buttons show the plane loader while the form posts. --}}
@php
    $class = match ($variant) {
        'secondary' => 'secondary-button',
        'danger' => 'danger-button',
        default => 'primary-button',
    };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$class, 'btn-sm' => $small]) }}>
        @if ($icon)<x-icon :name="$icon" />@endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$class, 'btn-sm' => $small]) }}>
        <span class="btn-label">@if ($icon)<x-icon :name="$icon" />@endif<span>{{ $slot }}</span></span>
        @if ($type === 'submit')
            <span class="btn-loader" aria-hidden="true"><x-anim.plane-loader :size="24" /></span>
        @endif
    </button>
@endif
