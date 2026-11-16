@props(['name', 'label', 'options' => [], 'value' => null, 'required' => false, 'hint' => null, 'full' => false, 'placeholder' => 'Choose…'])
{{-- Select with label, required star, old value and error text. $options: [value => label]. --}}
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
    $current = old($key, $value instanceof \BackedEnum ? $value->value : $value);
@endphp
<label @class(['c-field', 'span-full' => $full, 'has-error' => $errors->has($key)]) for="{{ $id }}">
    <span>{{ $label }}@if ($required)<b class="required-star" title="Required">*</b>@endif</span>
    <select id="{{ $id }}" name="{{ $name }}" @required($required)
        @if ($errors->has($key)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->except('id') }}>
        @if ($placeholder !== false)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint)
        <small class="c-field-hint">{{ $hint }}</small>
    @endif
    <span class="c-form-error" id="{{ $id }}-error">@error($key){{ $message }}@enderror</span>
</label>
