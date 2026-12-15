<?php

namespace App\Services\Notifications;

use App\Models\Booking;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The daily messages of the due-date channel, sent from 09:00 company time:
 * one for every payment due that day, then one list of everything still overdue.
 * A booking that has been paid is no longer awaiting payment, so its reminders stop by themselves.
 */
class DueDateReminders
{
    private const FROM_HOUR = 9;

    public function __construct(private readonly DiscordAlerts $discord) {}

    /**
     * Safe to run as often as wanted: nothing is posted twice.
     *
     * @return array{today: int, overdue: int}
     */
    public function run(?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now(Settings::timezone()))->copy()->timezone(Settings::timezone());

        if ($now->hour < self::FROM_HOUR) {
            return ['today' => 0, 'overdue' => 0];
        }

        return ['today' => $this->dueToday($now->toDateString()), 'overdue' => $this->overdue($now)];
    }

    private function dueToday(string $day): int
    {
        $count = 0;

        Booking::query()->awaitingPayment()
            ->whereDate('due_date', $day)
            ->where(fn ($query) => $query->whereNull('due_reminder_for')->orWhereDate('due_reminder_for', '!=', $day))
            ->with(['creator', 'passengers'])
            ->chunkById(100, function ($bookings) use ($day, &$count): void {
                foreach ($bookings as $booking) {
                    // Marked first, so two runs at the same moment post once. Not an edit of the file.
                    Booking::query()->toBase()->where('id', $booking->id)->update(['due_reminder_for' => $day]);
                    $this->discord->paymentDueToday($booking);
                    $count++;
                }
            });

        return $count;
    }

    private function overdue(Carbon $now): int
    {
        $bookings = Booking::query()->awaitingPayment()
            ->whereDate('due_date', '<', $now->toDateString())
            ->with('creator')
            ->orderBy('due_date')
            ->get();

        if ($bookings->isEmpty() || ! Cache::add('yf.due-overdue.'.$now->toDateString(), true, $now->copy()->addDay())) {
            return 0;
        }

        $this->discord->overduePayments($bookings, $now);

        return $bookings->count();
    }
}
