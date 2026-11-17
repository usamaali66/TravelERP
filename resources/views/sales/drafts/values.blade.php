{{-- The filled-in fields of a draft, as a table (used on screen, in the PDF and in the e-mail). --}}
<table role="presentation" width="100%" cellpadding="8" cellspacing="0" @if ($mail ?? false) style="background:#f2f7fe;border-radius:14px;font-size:14px;" @else class="draft-values" @endif>
    @foreach ($draft->type->fields() as $field)
        @continue($field['type'] === 'file')
        @php($value = $draft->value($field['key']))
        <tr>
            <td style="color:#5b6b86;vertical-align:top;width:40%">{{ $field['label'] }}</td>
            <td style="white-space:pre-line">
                @if ($value === null || $value === '')
                    —
                @elseif ($field['type'] === 'date')
                    {{ fmt_date($value) }}
                @elseif ($field['type'] === 'number')
                    {{ number_format((float) $value, 2) }}
                @else
                    {{ $value }}
                @endif
            </td>
        </tr>
    @endforeach
</table>
