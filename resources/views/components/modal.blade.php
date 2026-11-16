@props(['id', 'title', 'wide' => false])
{{-- Native <dialog> in the template style. Open with data-dialog-open="#id", close with data-dialog-close. --}}
<dialog id="{{ $id }}" {{ $attributes->class(['dialog-wide' => $wide]) }} aria-labelledby="{{ $id }}-title">
    <div class="dialog-heading">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="icon-button" data-dialog-close aria-label="Close"><x-icon name="x" /></button>
    </div>
    <div class="dialog-body">
        {{ $slot }}
    </div>
    @isset($footer)
        <div class="dialog-footer">{{ $footer }}</div>
    @endisset
</dialog>
