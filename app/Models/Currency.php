<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Cache;

class Currency extends BaseModel
{
    use HasFactory;

    public const BASE = 'GBP';

    private const CACHE_KEY = 'yf.currencies';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_base' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Active currency codes, base currency first: code => name.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => self::query()
            ->where('is_active', true)
            ->orderByDesc('is_base')
            ->orderBy('code')
            ->pluck('name', 'code')
            ->all());
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::options()));
    }
}
