@props(['size' => 44, 'label' => 'Loading'])
{{-- A small plane orbiting a dotted circle. Also used inside buttons while submitting. --}}
<span {{ $attributes->class(['plane-loader']) }} style="--size: {{ (int) $size }}px" role="status" aria-label="{{ $label }}">
    <span class="ring"></span>
    <span class="orbiter">
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 12.500 21 4l-5.500 16-3.800-6.200z"/></svg>
    </span>
</span>
