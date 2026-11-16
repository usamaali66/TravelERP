@props(['name', 'label', 'value' => null, 'required' => false, 'hint' => null, 'full' => true, 'rows' => 4])
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
@endphp
<label @class(['c-field', 'span-full' => $full, 'has-error' => $errors->has($key)]) for="{{ $id }}">
    <span>{{ $label }}@if ($required)<b class="required-star" title="Required">*</b>@endif</span>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required)
        @if ($errors->has($key)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->except('id') }}>{{ old($key, $value) }}</textarea>
    @if ($hint)
        <small class="c-field-hint">{{ $hint }}</small>
    @endif
    <span class="c-form-error" id="{{ $id }}-error">@error($key){{ $message }}@enderror</span>
</label>
