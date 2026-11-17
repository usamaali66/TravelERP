{{-- One passenger block. Used for the rendered rows and, with __INDEX__, as the template JS clones. --}}
@php
    $p = (array) $passenger;
    $key = 'passengers.'.$i;
    $err = fn ($field) => is_numeric($i) ? $errors->first($key.'.'.$field) : '';
@endphp
<fieldset class="passenger-block" data-passenger>
    <legend><span class="passenger-number">Passenger {{ is_numeric($i) ? $i + 1 : '' }}</span> <small class="muted" data-passenger-total></small></legend>
    <div class="c-form-grid cols-4">
        @foreach ([
            ['title', 'Title', 'select', true], ['first_name', 'First name', 'text', true], ['middle_name', 'Middle name', 'text', false],
            ['surname', 'Surname', 'text', true], ['date_of_birth', 'Date of birth', 'date', true], ['fare', 'Fare (GBP)', 'money', true],
            ['admin_fees', 'Admin fees', 'money', false], ['additional_taxes', 'Additional taxes', 'money', false],
            ['card_charges_deduction', 'Card charges deduction', 'money', false], ['payment_received_from_card', 'Received from card', 'money', false],
            ['eticket_number', 'E-ticket number', 'text', false],
        ] as [$field, $label, $type, $required])
            <label @class(['c-field', 'has-error' => $err($field) !== ''])>
                <span>{{ $label }}@if ($required)<b class="required-star">*</b>@endif</span>
                @if ($type === 'select')
                    <select name="passengers[{{ $i }}][{{ $field }}]" @required($required)>
                        <option value="">Choose…</option>
                        @foreach ($titles as $value => $text)
                            <option value="{{ $value }}" @selected(($p[$field] ?? '') === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                @else
                    <input name="passengers[{{ $i }}][{{ $field }}]"
                        type="{{ $type === 'money' ? 'number' : $type }}"
                        @if ($type === 'money') step="0.01" min="0" inputmode="decimal" data-pax="{{ $field }}" @endif
                        @if ($type === 'date') max="{{ now()->subDay()->toDateString() }}" @endif
                        value="{{ $type === 'money' && isset($p[$field]) && $p[$field] !== '' ? number_format((float) $p[$field], 2, '.', '') : ($p[$field] ?? ($type === 'money' && $field !== 'fare' ? '0.00' : '')) }}"
                        @required($required)>
                @endif
                <span class="c-form-error">{{ $err($field) }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
