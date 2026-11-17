<?php

namespace App\Console\Commands;

use App\Services\Notifications\ReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:due-alerts')]
#[Description('Notify agents of overdue partial payments (one notification per booking per day)')]
class SendDueAlerts extends Command
{
    public function handle(ReminderService $reminders): int
    {
        $count = $reminders->dueAlerts();
        $this->info($count === 0 ? 'payments:due-alerts - nothing to do.' : "payments:due-alerts - {$count} alert(s) created.");

        return self::SUCCESS;
    }
}
