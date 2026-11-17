<?php

namespace App\Services\Currency;

use App\Models\Currency;
use App\Models\ExchangeRate;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Manual exchange rates: "1 unit of the currency = X GBP".
 * Lookup = latest effective_date on or before the date, ties broken by the highest id.
 */
class RateService
{
    /**
     * The rate in force, or null when none was typed in yet. GBP is always 1.
     */
    public function find(string $currency, DateTimeInterface|string|null $date = null): ?string
    {
        $currency = strtoupper($currency);

        if ($currency === Currency::BASE) {
            return '1';
        }

        $day = $date === null ? company_today()->toDateString() : Carbon::parse($date)->toDateString();

        $rate = ExchangeRate::query()
            ->where('currency_code', $currency)
            ->whereDate('effective_date', '<=', $day)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->value('rate_to_gbp');

        return $rate === null ? null : (string) $rate;
    }

    /**
     * Like find(), but a missing rate is a validation error (never an exception page).
     */
    public function rate(string $currency, DateTimeInterface|string|null $date = null, string $field = 'supplier_cost_currency'): string
    {
        $rate = $this->find($currency, $date);

        if ($rate === null) {
            throw ValidationException::withMessages([$field => self::missingMessage($currency)]);
        }

        return $rate;
    }

    public static function missingMessage(string $currency): string
    {
        return 'No exchange rate for '.strtoupper($currency).'. Add one in Exchange rates.';
    }
}
