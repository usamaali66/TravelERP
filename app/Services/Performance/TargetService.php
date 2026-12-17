<?php

namespace App\Services\Performance;

use App\Models\AgentTarget;
use App\Models\Booking;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * Agent targets. A change adds a new row, so an earlier month is always judged
 * against the target that was in force then.
 */
class TargetService
{
    /**
     * The target in force for a user on a date (latest effective_from on or before it).
     */
    public function inForce(int $userId, Carbon $date): ?AgentTarget
    {
        return AgentTarget::query()
            ->where('user_id', $userId)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Target, achieved so far, remaining and percent for one user in one month.
     *
     * @return array{target: ?AgentTarget, target_profit: ?string, target_bookings: ?int, profit: string, bookings: int,
     *               remaining_profit: ?string, remaining_bookings: ?int, percent: float, profit_percent: float, bookings_percent: float, reached: bool}
     */
    public function progress(User $user, ?Carbon $month = null): array
    {
        $month = ($month ?? Carbon::now(Settings::timezone()))->copy()->startOfMonth();
        [$from, $to] = $this->monthRangeUtc($month);

        $target = $this->inForce($user->id, $month->copy()->endOfMonth());

        $bookings = Booking::query()->where('created_by', $user->id)->whereBetween('issued_at', [$from, $to])
            ->issuedOrClear();
        $profit = Money::round((string) (clone $bookings)->sum('profit'));
        // Bookings are every file made that month, in any stage; profit is that of the files issued that month.
        $count = Booking::query()->where('created_by', $user->id)->whereBetween('created_at', [$from, $to])->count();

        $targetProfit = $target?->target_profit_gbp;
        $targetBookings = $target?->target_bookings;

        $percent = 0.0;
        if ($targetProfit !== null && Money::isPositive($targetProfit)) {
            $percent = (float) Money::percent($profit, $targetProfit);
        } elseif ($targetBookings !== null && $targetBookings > 0) {
            $percent = round($count / $targetBookings * 100, 1);
        }

        return [
            'target' => $target,
            'target_profit' => $targetProfit === null ? null : (string) $targetProfit,
            'target_bookings' => $targetBookings,
            'profit' => $profit,
            'bookings' => $count,
            'remaining_profit' => $targetProfit === null ? null : Money::round(Money::max('0', Money::sub($targetProfit, $profit))),
            'remaining_bookings' => $targetBookings === null ? null : max(0, $targetBookings - $count),
            'percent' => max(0.0, $percent),
            // Each target on its own, for the strip that shows both.
            'profit_percent' => $targetProfit !== null && Money::isPositive($targetProfit) ? max(0.0, (float) Money::percent($profit, $targetProfit)) : 0.0,
            'bookings_percent' => $targetBookings !== null && $targetBookings > 0 ? round($count / $targetBookings * 100, 1) : 0.0,
            'reached' => $percent >= 100,
        ];
    }

    /**
     * First and last instant of a company-time-zone month, in UTC (how timestamps are stored).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function monthRangeUtc(Carbon $month): array
    {
        $start = Carbon::create($month->year, $month->month, 1, 0, 0, 0, Settings::timezone());

        return [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()];
    }
}
