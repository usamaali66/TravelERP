<?php

namespace App\Console\Commands;

use App\Services\Performance\TargetAlertService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('targets:check')]
#[Description('Notify agents who reached the target alert percentage this month (once per month)')]
class CheckTargets extends Command
{
    public function handle(TargetAlertService $targets): int
    {
        $count = $targets->check();
        $this->info($count === 0 ? 'targets:check - nothing to do.' : "targets:check - {$count} agent(s) notified.");

        return self::SUCCESS;
    }
}
