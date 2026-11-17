<?php

namespace App\Console\Commands;

use App\Models\LeaveBalance;
use App\Models\User;
use App\Services\Access\UserService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('leave:rollover {--year= : Year to create (default: the current year in the company time zone)}')]
#[Description('Create the leave balances and holiday allowance of every active employee for the new year')]
class LeaveRollover extends Command
{
    public function handle(UserService $users): int
    {
        $year = (int) ($this->option('year') ?: company_today()->year);
        $before = LeaveBalance::query()->where('year', $year)->count();

        User::query()->active()->each(fn (User $user) => $users->ensureAccounts($user, $year));

        $created = LeaveBalance::query()->where('year', $year)->count() - $before;
        $this->info($created === 0 ? "leave:rollover - {$year} balances already exist, nothing to do." : "leave:rollover - created {$year} balances for {$created} employee(s).");

        return self::SUCCESS;
    }
}
