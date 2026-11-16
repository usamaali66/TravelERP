@props(['name', 'label', 'value' => null, 'required' => false, 'hint' => null, 'full' => false, 'type' => 'date'])
{{-- Native date / datetime-local / month / time picker. Accepts a Carbon value or a string. --}}
@php
    $format = match ($type) {
        'datetime-local' => 'Y-m-d\TH:i',
        'month' => 'Y-m',
        'time' => 'H:i',
        default => 'Y-m-d',
    };
    if ($value instanceof \DateTimeInterface) {
        $value = $value->format($format);
    } elseif ($type === 'time' && is_string($value)) {
        $value = substr($value, 0, 5);
    }
@endphp
<x-form.input :name="$name" :label="$label" :type="$type" :value="$value" :required="$required" :hint="$hint" :full="$full" {{ $attributes }} />
