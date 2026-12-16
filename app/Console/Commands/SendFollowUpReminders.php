<?php

namespace App\Console\Commands;

use App\Services\Followup\FollowUpService;
use App\Services\Notifications\ReminderHeartbeat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('followups:remind')]
#[Description('Post the "call now" message to the follow-up Discord channel when a callback time arrives')]
class SendFollowUpReminders extends Command
{
    public function handle(FollowUpService $followUps): int
    {
        ReminderHeartbeat::beat();
        $count = $followUps->remindDue();
        $this->info($count === 0 ? 'followups:remind - nothing to do.' : "followups:remind - {$count} reminder(s) posted.");

        return self::SUCCESS;
    }
}
