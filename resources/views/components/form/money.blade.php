@props(['name', 'label', 'value' => null, 'required' => false, 'hint' => null, 'full' => false, 'currency' => null, 'min' => '0'])
{{-- Money amount: two decimals, never negative unless min is changed. The server recomputes every derived figure. --}}
@php($labelText = $currency ? $label.' ('.$currency.')' : $label)
<x-form.input :name="$name" :label="$labelText" type="number" :value="$value === null || $value === '' ? null : number_format((float) $value, 2, '.', '')"
    :required="$required" :hint="$hint" :full="$full" step="0.01" :min="$min" inputmode="decimal" {{ $attributes }} />
