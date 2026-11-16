@props(['name', 'label', 'required' => false, 'hint' => null, 'full' => false, 'multiple' => false, 'accept' => null])
{{-- File upload. Size limit and allowed types come from settings; the server checks the real MIME type. --}}
@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
    $types = array_filter(array_map('trim', explode(',', (string) setting('upload_allowed_types', 'jpg,jpeg,png,webp,pdf'))));
    $accept ??= implode(',', array_map(fn ($type) => '.'.$type, $types));
    $hint ??= strtoupper(implode(', ', $types)).' · up to '.setting('upload_max_mb', 10).' MB'.($multiple ? ' each' : '');
@endphp
<label @class(['c-field', 'span-full' => $full, 'has-error' => $errors->has($key) || $errors->has($key.'.*')]) for="{{ $id }}">
    <span>{{ $label }}@if ($required)<b class="required-star" title="Required">*</b>@endif</span>
    <input id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" type="file" accept="{{ $accept }}" @if ($multiple) multiple @endif @required($required) {{ $attributes->except('id') }}>
    <small class="c-field-hint">{{ $hint }}</small>
    <span class="c-form-error" id="{{ $id }}-error">@error($key){{ $message }}@enderror @error($key.'.*'){{ $message }}@enderror</span>
</label>
