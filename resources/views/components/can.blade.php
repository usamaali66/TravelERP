@props(['feature', 'switch' => 'view'])
{{-- UI layer (convenience only): hides its content when the user's role lacks the switch. The server still checks. --}}
@if (auth()->user()?->canDo($feature, $switch))
    {{ $slot }}
@endif
