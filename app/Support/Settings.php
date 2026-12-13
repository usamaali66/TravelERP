<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Every business number lives in the settings table. Read through Settings::get('key').
 * Values are cached and the cache is busted on save.
 */
final class Settings
{
    private const CACHE_KEY = 'yf.settings';

    /** @var array<string, string|null>|null */
    private static ?array $loaded = null;

    /**
     * The saved value, then $default, then the default in config/yourflights.php.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $values = self::all();

        if (array_key_exists($key, $values) && $values[$key] !== null) {
            return $values[$key];
        }

        return $default ?? (config("yourflights.settings.{$key}")[0] ?? null);
    }

    public static function int(string $key, ?int $default = null): int
    {
        return (int) self::get($key, $default);
    }

    public static function bool(string $key, ?bool $default = null): bool
    {
        return filter_var(self::get($key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    public static function string(string $key, ?string $default = null): string
    {
        return (string) self::get($key, $default);
    }

    /**
     * Comma-separated integers, e.g. reminder_send_days = "3,1".
     *
     * @return list<int>
     */
    public static function intList(string $key): array
    {
        $parts = array_filter(array_map('trim', explode(',', self::string($key))), fn (string $part): bool => $part !== '');

        return array_values(array_unique(array_map('intval', $parts)));
    }

    public static function timezone(): string
    {
        $zone = self::string('timezone', 'Asia/Karachi');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : 'Asia/Karachi';
    }

    /**
     * Time zone of attendance: check-in and check-out times, shift times, late and left early.
     * It can differ from the company time zone (e.g. staff in Pakistan, company clock on UK time).
     */
    public static function attendanceTimezone(): string
    {
        $zone = self::string('attendance_timezone', 'Asia/Karachi');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : 'Asia/Karachi';
    }

    public static function set(string $key, mixed $value): void
    {
        $definition = config("yourflights.settings.{$key}", [null, 'string', 'General', $key]);

        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->fill([
            'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            'type' => $setting->type ?: $definition[1],
            'group' => $setting->group ?: $definition[2],
            'label' => $setting->label ?: $definition[3],
        ])->save();

        self::flush();
    }

    /**
     * @return array<string, string|null>
     */
    public static function all(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        try {
            return self::$loaded = Cache::rememberForever(self::CACHE_KEY, function (): array {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return Setting::query()->pluck('value', 'key')->all();
            });
        } catch (Throwable) {
            // The database is not reachable yet (first install): fall back to config defaults.
            return [];
        }
    }

    public static function flush(): void
    {
        self::$loaded = null;
        Cache::forget(self::CACHE_KEY);
    }
}
