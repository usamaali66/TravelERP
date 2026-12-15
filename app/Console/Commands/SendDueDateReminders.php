<?php

namespace App\Console\Commands;

use App\Services\Notifications\DueDateReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('duedates:remind')]
#[Description('Post payments due today, and the overdue list, to the due-date Discord channel')]
class SendDueDateReminders extends Command
{
    public function handle(DueDateReminders $reminders): int
    {
        $sent = $reminders->run();
        $this->info($sent['today'] === 0 && $sent['overdue'] === 0
            ? 'duedates:remind - nothing to do.'
            : "duedates:remind - {$sent['today']} due today, {$sent['overdue']} overdue listed.");

        return self::SUCCESS;
    }
}
