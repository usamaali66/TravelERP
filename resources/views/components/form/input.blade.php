@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'full' => false])
{{-- Text-like input with label, required star, old value and error text. --}}
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
    $current = $type === 'password' ? '' : old($key, $value);
@endphp
<label @class(['c-field', 'span-full' => $full, 'has-error' => $errors->has($key)]) for="{{ $id }}">
    <span>{{ $label }}@if ($required)<b class="required-star" title="Required">*</b>@endif</span>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}"
        @required($required) @if ($errors->has($key)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->except('id') }}>
    @if ($hint)
        <small class="c-field-hint">{{ $hint }}</small>
    @endif
    <span class="c-form-error" id="{{ $id }}-error">@error($key){{ $message }}@enderror</span>
</label>
