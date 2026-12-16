<?php

namespace App\Services\Notifications;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * When the every-minute job last ran, so the portal knows whether the server's cron job is working.
 */
class ReminderHeartbeat
{
    private const KEY = 'yf.scheduler.last_run';

    private const SILENT_AFTER_MINUTES = 3;

    public static function beat(): void
    {
        Cache::forever(self::KEY, Carbon::now()->getTimestamp());
    }

    public static function lastRun(): ?Carbon
    {
        $timestamp = Cache::get(self::KEY);

        return $timestamp === null ? null : Carbon::createFromTimestampUTC((int) $timestamp);
    }

    public static function isRunning(): bool
    {
        return self::lastRun()?->greaterThan(Carbon::now()->subMinutes(self::SILENT_AFTER_MINUTES)) ?? false;
    }
}
