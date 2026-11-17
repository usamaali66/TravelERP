{{-- One form field from a field definition array. Used by crud.form and by custom forms that share definitions. --}}
@php
    $name = $field['name'];
    $value = array_key_exists('value', $field) ? $field['value'] : ($record ? data_get($record, $name) : ($field['default'] ?? null));
    $required = (bool) ($field['required'] ?? false);
    $full = (bool) ($field['full'] ?? false);
    $hint = $field['hint'] ?? null;
    $attrs = new \Illuminate\View\ComponentAttributeBag($field['attributes'] ?? []);
@endphp
@switch($field['type'] ?? 'text')
    @case('select')
        <x-form.select :name="$name" :label="$field['label']" :options="$field['options'] ?? []" :value="$value" :required="$required" :hint="$hint" :full="$full" :placeholder="$field['placeholder'] ?? 'Choose…'" :attributes="$attrs" />
        @break
    @case('textarea')
        <x-form.textarea :name="$name" :label="$field['label']" :value="$value" :required="$required" :hint="$hint" :rows="$field['rows'] ?? 4" :attributes="$attrs" />
        @break
    @case('checkbox')
        <div @class(['span-full' => $full])>
            <x-form.checkbox :name="$name" :label="$field['label']" :checked="$record ? (bool) $value : (bool) ($field['default'] ?? false)" :hint="$hint" :switch="true" :attributes="$attrs" />
        </div>
        @break
    @case('money')
        <x-form.money :name="$name" :label="$field['label']" :value="$value" :required="$required" :hint="$hint" :full="$full" :currency="$field['currency'] ?? null" :attributes="$attrs" />
        @break
    @case('date')
    @case('time')
    @case('month')
    @case('datetime-local')
        <x-form.date :name="$name" :label="$field['label']" :type="$field['type']" :value="$value" :required="$required" :hint="$hint" :full="$full" :attributes="$attrs" />
        @break
    @case('file')
        <x-form.file :name="$name" :label="$field['label']" :required="$required" :hint="$hint" :full="$full" :attributes="$attrs" />
        @break
    @default
        <x-form.input :name="$name" :label="$field['label']" :type="$field['type'] ?? 'text'" :value="$value" :required="$required" :hint="$hint" :full="$full" :attributes="$attrs" />
@endswitch
