<?php

namespace App\Console\Commands;

use App\Services\Notifications\ReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('discord:daily-digest {--force : Send even if today\'s digest was already sent}')]
#[Description('Post the daily reminder (flights, overdue payments, missed follow-ups) to the company Discord channel')]
class SendDailyDigest extends Command
{
    public function handle(ReminderService $reminders): int
    {
        $key = 'yf.digest.'.company_today()->toDateString();

        // Once per day: a second run the same day does nothing.
        if (! $this->option('force') && ! Cache::add($key, true, now()->addDays(2))) {
            $this->info('discord:daily-digest - already sent today, nothing to do.');

            return self::SUCCESS;
        }

        $status = $reminders->dailyDigest();
        $this->info('discord:daily-digest - '.$status.'.');

        return self::SUCCESS;
    }
}
