<?php

namespace App\Console\Commands;

use App\Services\Followup\FollowUpService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('followups:flag-overdue')]
#[Description('Notify the agent and their manager once when a follow-up turns red')]
class FlagOverdueFollowUps extends Command
{
    public function handle(FollowUpService $followUps): int
    {
        $count = $followUps->flagOverdue();
        $this->info($count === 0 ? 'followups:flag-overdue - nothing to do.' : "followups:flag-overdue - {$count} follow-up(s) flagged.");

        return self::SUCCESS;
    }
}
