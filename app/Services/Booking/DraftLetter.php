<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\BookingPassenger;
use App\Models\DraftType;

/**
 * Letter fields of a draft: a "template:" text whose {words} are filled in from the booking and the draft's own fields.
 * Booking facts are written into the text when the draft is started; the rest ({new_travel_dates}, {change_fee} ...)
 * stays in curly brackets until the letter is shown, so a later change of the date also changes the letter.
 */
final class DraftLetter
{
    /** Printed where nothing is known yet, so it can be completed by hand. */
    private const BLANK = '________';

    public static function start(string $template, Booking $booking): string
    {
        return self::replace($template, self::bookingWords($booking));
    }

    /**
     * The text of one draft field as the customer reads it.
     */
    public static function text(BookingDraft $draft, string $key): string
    {
        $text = self::replace((string) $draft->value($key), [...self::draftWords($draft), ...self::bookingWords($draft->booking)]);

        return (string) preg_replace('/\{[a-z0-9_]+\}/', self::BLANK, $text);
    }

    /**
     * Fields written as a letter: shown as running text, not as a table row.
     *
     * @return list<array{key: string, label: string, type: string}>
     */
    public static function fields(DraftType $type): array
    {
        return array_values(array_filter($type->fields(), fn (array $field): bool => ! empty($field['template'])));
    }

    /**
     * @param  array<string, string>  $words
     */
    private static function replace(string $text, array $words): string
    {
        foreach ($words as $word => $value) {
            if ($value !== '') {
                $text = str_replace('{'.$word.'}', $value, $text);
            }
        }

        return $text;
    }

    /**
     * @return array<string, string>
     */
    private static function bookingWords(Booking $booking): array
    {
        $lead = $booking->passengers->first();

        return [
            'lead_passenger' => $lead instanceof BookingPassenger ? trim(lookup_label('titles', $lead->title).' '.$lead->fullName(), ' —') : $booking->customer_name,
            'customer' => (string) $booking->customer_name,
            'eticket_numbers' => $booking->passengers->pluck('eticket_number')->filter()->implode(', '),
            'invoice_no' => (string) $booking->invoice_no,
            'pnr' => (string) $booking->pnr,
            'route' => $booking->route(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function draftWords(BookingDraft $draft): array
    {
        $words = [];

        foreach ($draft->type->fields() as $field) {
            $value = $draft->value($field['key']);
            if (empty($field['template']) && is_scalar($value) && (string) $value !== '') {
                $words[$field['key']] = match ($field['type']) {
                    'date' => fmt_date((string) $value),
                    'number' => number_format((float) $value, 2),
                    default => (string) $value,
                };
            }
        }

        $departure = $words['new_departure_date'] ?? '';
        $return = $words['new_return_date'] ?? '';
        $words['new_travel_dates'] = $departure === '' || $return === '' ? $departure : $departure.' (departure) and '.$return.' (return)';

        return $words;
    }
}
