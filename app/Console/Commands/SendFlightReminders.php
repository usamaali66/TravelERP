<?php

namespace App\Console\Commands;

use App\Services\Notifications\ReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('flights:remind')]
#[Description('Discord message and e-mail to the agent, and e-mail to the client, for flights departing on the reminder days')]
class SendFlightReminders extends Command
{
    public function handle(ReminderService $reminders): int
    {
        $result = $reminders->sendFlightReminders();
        $total = array_sum($result);

        $this->info($total === 0
            ? 'flights:remind - nothing to send.'
            : "flights:remind - sent {$result['sent']}, skipped {$result['skipped']}, failed {$result['failed']}.");

        return self::SUCCESS;
    }
}
