{{-- The filled-in fields of a draft, as a table (used on screen and in the e-mail). --}}
<table role="presentation" width="100%" cellpadding="8" cellspacing="0" @if ($mail ?? false) style="background:#f2f7fe;border-radius:14px;font-size:14px;" @else class="draft-values" @endif>
    @foreach ($draft->type->fields() as $field)
        @continue($field['type'] === 'file' || ! empty($field['template']))
        @php($value = $draft->value($field['key']))
        <tr>
            <td style="color:#5b6b86;vertical-align:top;width:40%">{{ $field['label'] }}</td>
            {{-- One line on purpose: pre-line keeps the line breaks of long answers, and would also show the template's own. --}}
            <td style="white-space:pre-line">{{ match (true) {
                $value === null || $value === '' => '—',
                $field['type'] === 'date' => fmt_date($value),
                $field['type'] === 'number' => number_format((float) $value, 2),
                default => $value,
            } }}</td>
        </tr>
    @endforeach
</table>
@foreach (\App\Services\Booking\DraftLetter::fields($draft->type) as $field)
    @if (filled($draft->value($field['key'])))
        @if ($mail ?? false)
            <p style="margin:18px 0 6px;font-weight:bold;">{{ $field['label'] }}</p>
            <p style="white-space:pre-line;border-left:4px solid #2f6fed;background:#f8fbff;padding:12px 16px;">{{ \App\Services\Booking\DraftLetter::text($draft, $field['key']) }}</p>
        @else
            <h3 class="mt">{{ $field['label'] }}</h3>
            <blockquote class="draft-letter">{{ \App\Services\Booking\DraftLetter::text($draft, $field['key']) }}</blockquote>
        @endif
    @endif
@endforeach
