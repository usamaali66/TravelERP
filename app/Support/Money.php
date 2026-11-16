<?php

namespace App\Support;

/**
 * Money arithmetic on decimal strings (bcmath). Floats are never used for money.
 *
 * Intermediate results keep extra precision; round() is called once, at the end.
 */
final class Money
{
    /** Working precision for intermediate results. */
    public const SCALE = 10;

    public static function normalize(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $value = str_replace([',', ' '], '', (string) $value);

        return is_numeric($value) ? self::plain($value) : '0';
    }

    public static function add(mixed ...$values): string
    {
        $total = '0';
        foreach ($values as $value) {
            $total = bcadd($total, self::normalize($value), self::SCALE);
        }

        return $total;
    }

    public static function sub(mixed $left, mixed ...$values): string
    {
        $total = self::normalize($left);
        foreach ($values as $value) {
            $total = bcsub($total, self::normalize($value), self::SCALE);
        }

        return $total;
    }

    public static function mul(mixed $left, mixed $right): string
    {
        return bcmul(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function div(mixed $left, mixed $right): string
    {
        $divisor = self::normalize($right);
        if (bccomp($divisor, '0', self::SCALE) === 0) {
            return '0';
        }

        return bcdiv(self::normalize($left), $divisor, self::SCALE);
    }

    /**
     * Round half up (away from zero) to the given number of decimal places.
     */
    public static function round(mixed $value, int $places = 2): string
    {
        $value = self::normalize($value);
        $negative = str_starts_with($value, '-');
        $absolute = ltrim($value, '-');
        $half = '0.'.str_repeat('0', $places).'5';
        $rounded = bcadd($absolute, $half, $places);

        if ($negative && bccomp($rounded, '0', $places) !== 0) {
            return '-'.$rounded;
        }

        return $rounded;
    }

    public static function compare(mixed $left, mixed $right): int
    {
        return bccomp(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function equals(mixed $left, mixed $right): bool
    {
        return self::compare(self::round($left), self::round($right)) === 0;
    }

    public static function isZero(mixed $value): bool
    {
        return self::compare($value, '0') === 0;
    }

    public static function isPositive(mixed $value): bool
    {
        return self::compare($value, '0') === 1;
    }

    public static function isNegative(mixed $value): bool
    {
        return self::compare($value, '0') === -1;
    }

    public static function min(mixed $left, mixed $right): string
    {
        return self::compare($left, $right) <= 0 ? self::normalize($left) : self::normalize($right);
    }

    public static function max(mixed $left, mixed $right): string
    {
        return self::compare($left, $right) >= 0 ? self::normalize($left) : self::normalize($right);
    }

    public static function floor(mixed $value): string
    {
        $value = self::normalize($value);
        $whole = bcadd($value, '0', 0);

        if (str_starts_with($value, '-') && bccomp($whole, $value, self::SCALE) !== 0) {
            return bcsub($whole, '1', 0);
        }

        return $whole;
    }

    /**
     * Percentage of $part in $whole, rounded to one decimal place. Zero when $whole is zero.
     */
    public static function percent(mixed $part, mixed $whole, int $places = 1): string
    {
        if (self::isZero($whole)) {
            return self::round('0', $places);
        }

        return self::round(self::mul(self::div($part, $whole), '100'), $places);
    }

    /**
     * "GBP 800.00". PKR can be shown without decimals (salary slips).
     */
    public static function format(mixed $value, string $currency = 'GBP', ?int $places = null): string
    {
        $places ??= 2;
        $rounded = self::round($value, $places);
        $negative = str_starts_with($rounded, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($rounded, '-')), 2, '');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return trim($currency.' '.($negative ? '-' : '').$whole.($places > 0 ? '.'.$fraction : ''));
    }

    /**
     * Thousands-separated number without a currency code.
     */
    public static function number(mixed $value, int $places = 2): string
    {
        return self::format($value, '', $places);
    }

    /**
     * Turn scientific notation or stray formats into a plain decimal string for bcmath.
     */
    private static function plain(string $value): string
    {
        if (stripos($value, 'e') !== false) {
            return rtrim(rtrim(sprintf('%.'.self::SCALE.'F', (float) $value), '0'), '.') ?: '0';
        }

        return ltrim($value, '+');
    }
}
