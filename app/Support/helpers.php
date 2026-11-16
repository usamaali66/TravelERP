<?php

use App\Support\Lookup;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;

if (! function_exists('setting')) {
    /**
     * Read a business setting (cached).
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('company_tz')) {
    function company_tz(): string
    {
        return Settings::timezone();
    }
}

if (! function_exists('company_now')) {
    /**
     * "Now" in the company time zone.
     */
    function company_now(): Carbon
    {
        return Carbon::now(Settings::timezone());
    }
}

if (! function_exists('company_today')) {
    /**
     * Today's date (midnight) in the company time zone.
     */
    function company_today(): Carbon
    {
        return Carbon::today(Settings::timezone());
    }
}

if (! function_exists('fmt_date')) {
    /**
     * "05 Mar 2026". Calendar dates are shown as stored; timestamps move to the company time zone.
     */
    function fmt_date(mixed $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        // A pure date (00:00:00 UTC from a `date` cast) must not shift across midnight.
        if ($date->format('H:i:s') === '00:00:00') {
            return $date->format('d M Y');
        }

        return $date->copy()->timezone(Settings::timezone())->format('d M Y');
    }
}

if (! function_exists('fmt_datetime')) {
    /**
     * "05 Mar 2026, 14:30" in the company time zone.
     */
    function fmt_datetime(mixed $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        return $date->copy()->timezone(Settings::timezone())->format('d M Y, H:i');
    }
}

if (! function_exists('fmt_time')) {
    /**
     * "09:12" from a time column.
     */
    function fmt_time(mixed $value, string $empty = '—'): string
    {
        if ($value === null || $value === '') {
            return $empty;
        }

        return substr((string) $value, 0, 5);
    }
}

if (! function_exists('money')) {
    /**
     * "GBP 800.00".
     */
    function money(mixed $value, string $currency = 'GBP', ?int $places = null): string
    {
        return Money::format($value, $currency, $places);
    }
}

if (! function_exists('lookup_label')) {
    function lookup_label(string $group, ?string $key): string
    {
        return Lookup::label($group, $key);
    }
}

if (! function_exists('toast')) {
    /**
     * Flash a pop-up toast for the next page ("New Booking Added!").
     */
    function toast(string $message, string $type = 'success'): void
    {
        session()->flash('toast', ['type' => $type, 'message' => $message]);
    }
}

if (! function_exists('asset_v')) {
    /**
     * asset() with a cache-busting version taken from the file's modification time.
     */
    function asset_v(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
