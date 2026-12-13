<?php

namespace App\Services\Payroll;

use App\Enums\PenaltyStatus;
use App\Enums\PenaltyTarget;
use App\Models\Attendance;
use App\Models\Penalty;
use App\Models\RestrictionRule;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\DiscordAlerts;
use App\Support\Money;
use App\Support\Settings;

/**
 * Every late arrival is fined (setting late_fine_amount_pkr, default PKR 300; 0 switches it off).
 * One fine per late attendance day; it goes on that month's salary slip like any agent penalty,
 * and the admin can give relief on it. The Creator is never fined.
 */
class LateFineService
{
    public const RULE_NAME = 'Late arrival';

    public function __construct(private readonly DiscordAlerts $discord) {}

    public static function amount(): string
    {
        return Money::round(Settings::get('late_fine_amount_pkr', '300'));
    }

    public static function enabled(): bool
    {
        return Money::isPositive(self::amount());
    }

    public function issue(Attendance $attendance, User $user): ?Penalty
    {
        if (! self::enabled() || ! $attendance->is_late || $user->role?->slug === Role::CREATOR) {
            return null;
        }

        $existing = Penalty::query()->where('attendance_id', $attendance->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $rule = RestrictionRule::query()->firstOrCreate(
            ['name' => self::RULE_NAME],
            ['default_amount' => self::amount(), 'currency' => 'PKR', 'applies_to' => PenaltyTarget::Agent->value, 'description' => 'Automatic: one fine for every late arrival (Settings → Payroll).', 'is_active' => true]
        );

        $shift = substr((string) $user->shift_start, 0, 5);

        $penalty = Penalty::query()->create([
            'applies_to' => PenaltyTarget::Agent,
            'user_id' => $user->id,
            'rule_id' => $rule->id,
            'amount' => self::amount(),
            'currency' => 'PKR',
            'penalty_date' => $attendance->date->toDateString(),
            'reason' => 'Late arrival: signed in at '.substr((string) $attendance->check_in, 0, 5).($shift !== '' ? ', shift starts '.$shift : '').'.',
            'status' => PenaltyStatus::Active,
            'attendance_id' => $attendance->id,
        ]);
        $this->discord->fine($penalty);

        return $penalty;
    }
}
