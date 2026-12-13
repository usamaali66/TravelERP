<?php

namespace App\Services\Leave;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Notifications\DiscordAlerts;
use App\Services\Payroll\LateFineService;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Attendance records itself: the first sign-in of the shift is the check-in,
 * the first sign-out is the check-out. All times are in the attendance time zone
 * (setting attendance_timezone), which may differ from the company time zone.
 *
 * A shift whose end is earlier than (or equal to) its start runs past midnight
 * (e.g. 18:15–03:00). Sign-ins and sign-outs after midnight, before the shift end,
 * belong to the shift that started the day before.
 */
class AttendanceService
{
    public function __construct(
        private readonly LateFineService $lateFines,
        private readonly DiscordAlerts $discord,
    ) {}

    /**
     * First sign-in of the shift creates the row (and, when late, the late fine).
     * Later sign-ins of the same shift change nothing.
     */
    public function checkIn(User $user, ?Carbon $at = null): Attendance
    {
        $at = $this->local($at);
        $shiftDate = $this->shiftDate($user, $at);

        $existing = $this->rowFor($user, $shiftDate);
        if ($existing !== null) {
            return $existing;
        }

        try {
            $attendance = Attendance::query()->create([
                'user_id' => $user->id,
                'date' => $shiftDate->toDateString(),
                'check_in' => $at->format('H:i:s'),
                'is_late' => $at->gt($this->shiftStart($user, $shiftDate)->addMinutes(Settings::int('late_grace_minutes', 0))),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two sign-ins at the same moment: the other one created the row first.
            return $this->rowFor($user, $shiftDate) ?? throw new LogicException('Attendance row missing after a duplicate insert.');
        }

        $this->discord->checkedIn($attendance, $user);

        if ($attendance->is_late) {
            $this->lateFines->issue($attendance, $user);
        }

        return $attendance;
    }

    /**
     * Sets the check-out once. Left early = before the shift end.
     */
    public function checkOut(User $user, ?Carbon $at = null): ?Attendance
    {
        $at = $this->local($at);
        $shiftDate = $this->shiftDate($user, $at);

        $attendance = $this->rowFor($user, $shiftDate);
        // Overnight shift signed out after the shift end: the open row is the previous day's.
        if ($attendance === null && $this->isOvernight($user)) {
            $previous = $shiftDate->copy()->subDay();
            if ($at->lte($this->shiftEnd($user, $previous)->addHours(12))) {
                $shiftDate = $previous;
                $attendance = $this->rowFor($user, $shiftDate);
            }
        }

        if ($attendance === null || $attendance->check_out !== null) {
            return $attendance;
        }

        $attendance->update([
            'check_out' => $at->format('H:i:s'),
            'left_early' => $at->lt($this->shiftEnd($user, $shiftDate)),
        ]);
        $this->discord->checkedOut($attendance, $user);

        return $attendance;
    }

    /**
     * Late = check-in after shift start + grace minutes (setting late_grace_minutes).
     */
    public function isLate(User $user, Carbon $at): bool
    {
        $at = $this->local($at);

        return $at->gt($this->shiftStart($user, $this->shiftDate($user, $at))->addMinutes(Settings::int('late_grace_minutes', 0)));
    }

    /**
     * True when the shift runs past midnight (end at or before start).
     */
    public function isOvernight(User $user): bool
    {
        return $this->normalizeTime($user->shift_end, '18:00:00') <= $this->normalizeTime($user->shift_start, '09:00:00');
    }

    /**
     * Number of late arrivals of a user in a month (used by the salary slip).
     */
    public function latesInMonth(int $userId, int $year, int $month): int
    {
        return Attendance::query()
            ->where('user_id', $userId)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->where('is_late', true)
            ->count();
    }

    private function local(?Carbon $at): Carbon
    {
        return ($at ?? Carbon::now())->copy()->timezone(Settings::attendanceTimezone());
    }

    /**
     * The calendar day the shift started on: for an overnight shift, a time before the shift end belongs to the day before.
     */
    private function shiftDate(User $user, Carbon $at): Carbon
    {
        $day = $at->copy()->startOfDay();

        if ($this->isOvernight($user) && $at->format('H:i:s') < $this->normalizeTime($user->shift_end, '18:00:00')) {
            return $day->subDay();
        }

        return $day;
    }

    private function shiftStart(User $user, Carbon $shiftDate): Carbon
    {
        return Carbon::parse($shiftDate->toDateString().' '.$this->normalizeTime($user->shift_start, '09:00:00'), $shiftDate->getTimezone());
    }

    private function shiftEnd(User $user, Carbon $shiftDate): Carbon
    {
        $end = Carbon::parse($shiftDate->toDateString().' '.$this->normalizeTime($user->shift_end, '18:00:00'), $shiftDate->getTimezone());

        return $this->isOvernight($user) ? $end->addDay() : $end;
    }

    private function rowFor(User $user, Carbon $shiftDate): ?Attendance
    {
        return Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $shiftDate->toDateString())
            ->first();
    }

    private function normalizeTime(?string $time, string $default): string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return $default;
        }

        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
