<?php

use App\Support\Settings;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler (run `php artisan schedule:run` every minute)
|--------------------------------------------------------------------------
| Times are in the company time zone; the two reminder times come from settings.
| Every command is idempotent and exits 0 with a log line when there is nothing to do.
*/

$zone = Settings::timezone();
$time = function (string $key, string $default): string {
    $value = Settings::string($key, $default);

    return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : $default;
};

Schedule::command('flights:remind')->dailyAt($time('flight_reminder_time', '09:00'))->timezone($zone)->withoutOverlapping();
Schedule::command('discord:daily-digest')->dailyAt($time('discord_daily_time', '13:00'))->timezone($zone)->withoutOverlapping();
Schedule::command('payments:due-alerts')->dailyAt('08:00')->timezone($zone)->withoutOverlapping();
Schedule::command('followups:flag-overdue')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('followups:remind')->everyMinute()->withoutOverlapping();
Schedule::command('duedates:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('targets:check')->hourly()->withoutOverlapping();
Schedule::command('documents:purge')->dailyAt('02:00')->timezone($zone)->withoutOverlapping();
Schedule::command('leave:rollover')->yearlyOn(1, 1, '00:10')->timezone($zone)->withoutOverlapping();
