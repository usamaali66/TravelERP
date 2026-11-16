@props(['title' => 'Nothing here yet', 'text' => null])
{{-- Every empty list shows the paper plane circling a small cloud. --}}
<div class="c-empty" data-anim="fade-in">
    <x-scenes.empty />
    <h3>{{ $title }}</h3>
    @if ($text)
        <p>{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
