<?php

namespace App\Support;

use App\Models\LookupValue;
use Illuminate\Support\Facades\Cache;

/**
 * Dropdown lists the client may change (titles, booking classes, payment methods ...).
 * They are rows in lookup_values, edited on the Lookups screen.
 */
final class Lookup
{
    private const CACHE_KEY = 'yf.lookups';

    /** @var array<string, array<string, array{label: string, active: bool}>>|null */
    private static ?array $loaded = null;

    /**
     * Active options of a group, in display order: key => label.
     *
     * @return array<string, string>
     */
    public static function options(string $group, ?string $keep = null): array
    {
        $options = [];
        foreach (self::group($group) as $key => $row) {
            // A deactivated value stays selectable on a record that already uses it.
            if ($row['active'] || $key === $keep) {
                $options[$key] = $row['label'];
            }
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function keys(string $group): array
    {
        return array_map('strval', array_keys(self::options($group)));
    }

    public static function label(string $group, ?string $key): string
    {
        if ($key === null || $key === '') {
            return '';
        }

        return self::group($group)[$key]['label'] ?? ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * @return array<string, string> group key => group label
     */
    public static function groups(): array
    {
        $groups = [];
        foreach (config('yourflights.lookups', []) as $key => $definition) {
            $groups[$key] = $definition[0];
        }

        return $groups;
    }

    public static function flush(): void
    {
        self::$loaded = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{label: string, active: bool}>
     */
    private static function group(string $group): array
    {
        self::$loaded ??= Cache::rememberForever(self::CACHE_KEY, function (): array {
            $all = [];
            foreach (LookupValue::query()->orderBy('sort')->orderBy('id')->get() as $row) {
                $all[$row->group][$row->key] = ['label' => $row->label, 'active' => (bool) $row->is_active];
            }

            return $all;
        });

        return self::$loaded[$group] ?? [];
    }
}
