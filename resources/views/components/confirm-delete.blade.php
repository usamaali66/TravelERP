@props(['title', 'action', 'cancel', 'what' => null, 'blocked' => null, 'button' => 'Delete', 'method' => 'DELETE'])
{{--
    The confirmation page every delete goes through (never a one-click delete).
    $blocked: a reason the record cannot be deleted; the Delete button is then not shown.
--}}
<div class="glass-card confirm-card" data-anim="zoom-in">
    <span class="confirm-icon"><x-icon name="alert" /></span>
    <h2>{{ $title }}</h2>
    @if ($what)
        <p>{{ $what }}</p>
    @endif

    {{ $slot }}

    @if ($blocked)
        <div class="alert alert-warning" role="alert">
            <x-icon name="info" />
            <span>{{ $blocked }}</span>
        </div>
        <div class="confirm-actions mt">
            <x-button variant="secondary" :href="$cancel" icon="arrow-left">Go back</x-button>
        </div>
    @else
        <form method="POST" action="{{ $action }}" class="confirm-actions">
            @csrf
            @method($method)
            <x-button variant="secondary" :href="$cancel">Cancel</x-button>
            <x-button type="submit" variant="danger" icon="trash">{{ $button }}</x-button>
        </form>
        <p class="confirm-hint mt">This cannot be undone from the screen.</p>
    @endif
</div>
