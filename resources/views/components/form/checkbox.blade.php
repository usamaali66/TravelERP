@props(['name', 'label', 'checked' => false, 'value' => '1', 'hint' => null, 'switch' => false])
{{-- Checkbox (or a springy switch with :switch="true"). Posts 0 when unticked so the server always gets a value. --}}
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
    $isOn = (bool) old($key, $checked);
@endphp
@if ($switch)
    <label class="checkout-toggle-row toggle-spring" for="{{ $id }}">
        <span class="checkout-toggle-copy">
            <strong>{{ $label }}</strong>
            @if ($hint)<small>{{ $hint }}</small>@endif
        </span>
        <span class="checkout-switch">
            <input type="hidden" name="{{ $name }}" value="0">
            <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($isOn) {{ $attributes->except('id') }}>
            <span aria-hidden="true"></span>
        </span>
    </label>
@else
    <label class="check-row" for="{{ $id }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($isOn) {{ $attributes->except('id') }}>
        <span>{{ $label }}@if ($hint) <small class="c-field-hint">{{ $hint }}</small>@endif</span>
    </label>
@endif
@error($key)<span class="c-form-error">{{ $message }}</span>@enderror
