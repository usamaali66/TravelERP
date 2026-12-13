<?php

namespace App\Services\Leave;

use App\Enums\LeaveStatus;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveDay;
use App\Models\User;
use App\Services\Notifications\DiscordAlerts;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave rules (client decisions): days are calendar days, inclusive, weekends and holidays count.
 * Planned days are used first, then emergency days; what the balance does not cover is unpaid.
 */
class LeaveService
{
    public function __construct(private readonly DiscordAlerts $discord) {}

    public function apply(User $user, string $from, string $to, ?string $reason, User $actor): Leave
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages(['to_date' => 'The leave cannot end before it starts.']);
        }
        if ($start->year !== $end->year) {
            throw ValidationException::withMessages(['to_date' => 'A leave must stay inside one calendar year. Split it in two.']);
        }

        $overlap = Leave::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', LeaveStatus::Rejected->value)
            ->whereDate('from_date', '<=', $end->toDateString())
            ->whereDate('to_date', '>=', $start->toDateString())
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['from_date' => 'This person already has leave on some of these days.']);
        }

        return DB::transaction(function () use ($user, $start, $end, $reason, $actor): Leave {
            $leave = Leave::query()->create([
                'user_id' => $user->id,
                'from_date' => $start->toDateString(),
                'to_date' => $end->toDateString(),
                'reason' => $reason,
                'status' => Settings::bool('leave_requires_approval') ? LeaveStatus::Pending : LeaveStatus::Approved,
                'created_by' => $actor->id,
            ]);

            $this->allocate($leave);
            $leave = $leave->fresh('days');
            $this->discord->leaveApplied($leave);

            return $leave;
        });
    }

    /**
     * Earliest days take the paid balance first: planned, then emergency, then unpaid.
     */
    private function allocate(Leave $leave): void
    {
        $balance = $this->balance($leave->user_id, (int) $leave->from_date->year, true);
        $planned = $balance->plannedLeft();
        $emergency = $balance->emergencyLeft();
        $counts = ['planned' => 0, 'emergency' => 0, 'unpaid' => 0];

        for ($day = $leave->from_date->copy(); $day->lte($leave->to_date); $day->addDay()) {
            $bucket = match (true) {
                $planned > 0 => LeaveDay::BUCKET_PLANNED,
                $emergency > 0 => LeaveDay::BUCKET_EMERGENCY,
                default => null,
            };

            if ($bucket === LeaveDay::BUCKET_PLANNED) {
                $planned--;
            } elseif ($bucket === LeaveDay::BUCKET_EMERGENCY) {
                $emergency--;
            }

            $leave->days()->create(['date' => $day->toDateString(), 'is_paid' => $bucket !== null, 'bucket' => $bucket]);
            $counts[$bucket ?? 'unpaid']++;
        }

        $balance->increment('planned_used', $counts['planned']);
        $balance->increment('emergency_used', $counts['emergency']);

        $leave->forceFill([
            'days_total' => array_sum($counts),
            'planned_days' => $counts['planned'],
            'emergency_days' => $counts['emergency'],
            'unpaid_days' => $counts['unpaid'],
        ])->saveQuietly();
    }

    /**
     * Give the used days back to the balance (delete or reject).
     */
    private function release(Leave $leave): void
    {
        $balance = $this->balance($leave->user_id, (int) $leave->from_date->year, true);
        $balance->forceFill([
            'planned_used' => max(0, $balance->planned_used - $leave->planned_days),
            'emergency_used' => max(0, $balance->emergency_used - $leave->emergency_days),
        ])->save();
        $leave->days()->delete();
    }

    public function decide(Leave $leave, LeaveStatus $status, User $actor): Leave
    {
        if ($leave->status !== LeaveStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'Only pending leave can be approved or rejected.']);
        }

        return DB::transaction(function () use ($leave, $status, $actor): Leave {
            if ($status === LeaveStatus::Rejected) {
                $this->release($leave);
            }
            $leave->update(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => now()]);
            $this->discord->leaveDecided($leave, $actor);

            return $leave;
        });
    }

    public function delete(Leave $leave): void
    {
        DB::transaction(function () use ($leave): void {
            if ($leave->status->holdsDays()) {
                $this->release($leave);
            }
            $leave->delete();
        });
    }

    /**
     * A missing balance row is created on first use, so a leave never fails.
     */
    public function balance(int $userId, int $year, bool $lock = false): LeaveBalance
    {
        LeaveBalance::query()->firstOrCreate(
            ['user_id' => $userId, 'year' => $year],
            ['planned_total' => Settings::int('leave_planned_days', 6), 'emergency_total' => Settings::int('leave_emergency_days', 6)]
        );

        $query = LeaveBalance::query()->where(['user_id' => $userId, 'year' => $year]);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    /**
     * Unpaid leave days of a person in a month (feeds the salary slip).
     */
    public function unpaidDaysInMonth(int $userId, int $year, int $month): int
    {
        return LeaveDay::query()
            ->whereHas('leave', fn ($q) => $q->where('user_id', $userId)->where('status', LeaveStatus::Approved->value))
            ->where('is_paid', false)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->count();
    }
}
