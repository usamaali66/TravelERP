@props(['status' => 'neutral', 'dot' => false])
{{-- Status badge. The text is always shown, so colour is never the only signal. status: success|info|warning|danger|neutral --}}
@php
    $class = match ($status) {
        'success', 'green' => 'green',
        'info', 'blue', 'primary' => 'blue',
        'warning', 'amber', 'yellow' => 'amber',
        'danger', 'red' => 'red',
        default => 'grey',
    };
@endphp
<span {{ $attributes->class(['c-status', $class]) }}>@if ($dot)<span class="status-dot" style="background: currentColor"></span>@endif{{ $slot }}</span>
