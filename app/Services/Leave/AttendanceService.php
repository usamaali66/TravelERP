<?php

namespace App\Services\Leave;

use App\Models\Attendance;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * Attendance records itself: the first sign-in of the day is the check-in,
 * the first sign-out is the check-out. All times are in the company time zone.
 */
class AttendanceService
{
    /**
     * First sign-in today creates the row. Later sign-ins that day change nothing.
     */
    public function checkIn(User $user, ?Carbon $at = null): Attendance
    {
        $at = ($at ?? Carbon::now())->copy()->timezone(Settings::timezone());

        return Attendance::query()->firstOrCreate(
            ['user_id' => $user->id, 'date' => $at->toDateString()],
            [
                'check_in' => $at->format('H:i:s'),
                'is_late' => $this->isLate($user, $at),
            ]
        );
    }

    /**
     * Sets the check-out once. Left early = before the shift end.
     */
    public function checkOut(User $user, ?Carbon $at = null): ?Attendance
    {
        $at = ($at ?? Carbon::now())->copy()->timezone(Settings::timezone());

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('date', $at->toDateString())
            ->first();

        if ($attendance === null || $attendance->check_out !== null) {
            return $attendance;
        }

        $attendance->update([
            'check_out' => $at->format('H:i:s'),
            'left_early' => $at->format('H:i:s') < $this->normalizeTime($user->shift_end, '18:00:00'),
        ]);

        return $attendance;
    }

    /**
     * Late = check-in after shift start + grace minutes (setting late_grace_minutes).
     */
    public function isLate(User $user, Carbon $at): bool
    {
        $start = Carbon::parse($at->toDateString().' '.$this->normalizeTime($user->shift_start, '09:00:00'), $at->getTimezone())
            ->addMinutes(Settings::int('late_grace_minutes', 0));

        return $at->gt($start);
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

    private function normalizeTime(?string $time, string $default): string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return $default;
        }

        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
