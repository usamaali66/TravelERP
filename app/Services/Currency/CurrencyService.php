<?php

namespace App\Services\Currency;

use App\Support\Money;
use DateTimeInterface;

/**
 * Converts between currencies through GBP using the manual rates.
 */
class CurrencyService
{
    public function __construct(private readonly RateService $rates) {}

    /**
     * Converted amount rounded to 2 dp, or null when a rate is missing.
     */
    public function convert(mixed $amount, string $from, string $to, DateTimeInterface|string|null $date = null): ?string
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to) {
            return Money::round($amount);
        }

        $fromRate = $this->rates->find($from, $date);
        $toRate = $this->rates->find($to, $date);

        if ($fromRate === null || $toRate === null) {
            return null;
        }

        return Money::round(Money::div(Money::mul($amount, $fromRate), $toRate));
    }

    /**
     * Amount in GBP with an explicit rate (the rate kept on a booking or payment).
     */
    public function toGbp(mixed $amount, mixed $rate): string
    {
        return Money::round(Money::mul($amount, $rate));
    }
}
