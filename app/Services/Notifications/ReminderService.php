<?php

namespace App\Services\Notifications;

use App\Enums\BookingStage;
use App\Enums\DiscordChannel;
use App\Mail\AgentFlightReminderMail;
use App\Mail\FlightReminderMail;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\ReminderLog;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Scheduled reminders. Every method is idempotent: running it twice sends nothing twice.
 */
class ReminderService
{
    public function __construct(private readonly DiscordNotifier $discord) {}

    /**
     * Flight reminders for bookings in the window, on the days in reminder_send_days:
     * a Discord message and an e-mail to the agent, and an e-mail to the client. Logged per channel and day.
     *
     * @return array{sent: int, skipped: int, failed: int}
     */
    public function sendFlightReminders(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today(Settings::timezone()))->copy()->startOfDay();
        $days = array_values(array_filter(Settings::intList('reminder_send_days'), fn (int $day): bool => $day >= Settings::int('reminder_min_days', 1) && $day <= Settings::int('reminder_max_days', 3)));
        $result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($days as $daysBefore) {
            $bookings = Booking::query()
                ->where('stage', '!=', BookingStage::Clear->value)
                ->whereDate('departure_date', $today->copy()->addDays($daysBefore)->toDateString())
                ->with('creator')
                ->get();

            foreach ($bookings as $booking) {
                foreach (ReminderLog::CHANNELS as $channel) {
                    $status = $this->remind($booking, $channel, $daysBefore);
                    if ($status !== null) {
                        $result[$status]++;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * One reminder on one channel. Returns null when it was already handled.
     */
    private function remind(Booking $booking, string $channel, int $daysBefore): ?string
    {
        // Claim the slot first: the unique key (booking, channel, days) makes a second run a no-op.
        try {
            $log = ReminderLog::query()->create([
                'booking_id' => $booking->id,
                'channel' => $channel,
                'days_before' => $daysBefore,
                'status' => 'pending',
            ]);
        } catch (QueryException) {
            return null;
        }

        [$status, $error] = match ($channel) {
            ReminderLog::CHANNEL_DISCORD => $this->discordReminder($booking, $daysBefore),
            ReminderLog::CHANNEL_AGENT_EMAIL => $this->agentEmailReminder($booking, $daysBefore),
            default => $this->emailReminder($booking, $daysBefore),
        };

        $log->update(['status' => $status, 'sent_at' => $status === ReminderLog::STATUS_SENT ? now() : null, 'error' => $error]);

        return $status;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function discordReminder(Booking $booking, int $daysBefore): array
    {
        $agent = $booking->creator;

        // The agent also sees it in the portal.
        $agent?->notify(new PortalNotification(
            PortalNotification::FLIGHT_REMINDER,
            'Flight in '.$daysBefore.' '.str('day')->plural($daysBefore),
            $booking->invoice_no.' · '.$booking->customer_name.' · '.$booking->route().' on '.fmt_date($booking->departure_date).'.',
            route('sales.bookings.show', $booking->id),
            ['booking_id' => $booking->id],
        ));

        if (! $this->discord->isConfigured(DiscordChannel::FlightReminders)) {
            $this->discord->send($this->flightLine($booking, $daysBefore, $agent), DiscordChannel::FlightReminders);

            return [ReminderLog::STATUS_SKIPPED, 'Discord webhook not configured'];
        }

        return $this->discord->send($this->flightLine($booking, $daysBefore, $agent), DiscordChannel::FlightReminders)
            ? [ReminderLog::STATUS_SENT, null]
            : [ReminderLog::STATUS_FAILED, 'Discord did not accept the message'];
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function emailReminder(Booking $booking, int $daysBefore): array
    {
        if (blank($booking->email)) {
            return [ReminderLog::STATUS_SKIPPED, 'No customer e-mail'];
        }

        return $this->queueMail($booking->email, new FlightReminderMail($booking, $daysBefore));
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function agentEmailReminder(Booking $booking, int $daysBefore): array
    {
        $agent = $booking->creator;

        if ($agent === null || $agent->trashed() || ! $agent->is_active) {
            return [ReminderLog::STATUS_SKIPPED, 'The file has no active agent'];
        }

        return $this->queueMail($agent->email, new AgentFlightReminderMail($booking, $daysBefore));
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function queueMail(string $address, Mailable $mail): array
    {
        try {
            Mail::to($address)->queue($mail);

            return [ReminderLog::STATUS_SENT, null];
        } catch (Throwable $e) {
            report($e);

            return [ReminderLog::STATUS_FAILED, mb_substr($e->getMessage(), 0, 450)];
        }
    }

    /**
     * Daily sales report to the #daily-sales-report channel: yesterday's files per agent,
     * then the reminders (flights, overdue payments, missed follow-ups). Sent once per day.
     */
    public function dailyDigest(?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::today(Settings::timezone()))->copy();
        $yesterday = $today->copy()->subDay()->startOfDay();

        $sales = Booking::query()
            ->whereBetween('created_at', [$yesterday->copy()->utc(), $yesterday->copy()->endOfDay()->utc()])
            ->with('creator')
            ->get()
            ->groupBy('created_by');
        $flights = Booking::query()->inReminderWindow()->with('creator')->orderBy('departure_date')->get();
        $overdue = Booking::query()->overdue()->with('creator')->orderBy('due_date')->get();
        $red = FollowUp::query()->withStatus('red')->with('assignee')->get();

        $lines = ['**'.Settings::string('company_name', 'Your Flight Hub Ltd').' · daily sales report · '.$today->format('d M Y').'**'];
        $lines[] = '';
        $lines[] = '📊 Files booked on '.$yesterday->format('d M').': '.$sales->flatten()->count().' · sales '.Money::format($sales->flatten()->sum('sale_price'));
        foreach ($sales->sortByDesc(fn ($files) => $files->sum('sale_price'))->take(20) as $files) {
            $lines[] = '• '.($files->first()->creator->name ?? 'Unknown').': '.$files->count().' '.str('file')->plural($files->count()).' · '.Money::format($files->sum('sale_price'));
        }
        $lines[] = '';
        $lines[] = '✈️ Flights in the next '.Settings::int('reminder_min_days', 1).'–'.Settings::int('reminder_max_days', 3).' days: '.$flights->count();
        foreach ($flights->take(15) as $booking) {
            $lines[] = '• '.$booking->invoice_no.' '.$booking->customer_name.' '.$booking->route().' '.$booking->departure_date->format('d M').' ('.$booking->creator?->name.')';
        }
        $lines[] = '💷 Overdue payments: '.$overdue->count();
        foreach ($overdue->take(15) as $booking) {
            $lines[] = '• '.$booking->invoice_no.' collect '.Money::format($booking->remaining).' ('.$booking->creator?->name.')';
        }
        $lines[] = '📞 Missed follow-ups: '.$red->count();

        $message = implode("\n", $lines);

        if (! $this->discord->isConfigured(DiscordChannel::DailySalesReport)) {
            $this->discord->send($message, DiscordChannel::DailySalesReport);

            return 'skipped';
        }

        return $this->discord->send($message, DiscordChannel::DailySalesReport) ? 'sent' : 'failed';
    }

    /**
     * "Call YFHL41 and collect GBP 500": one notification per overdue booking per day, until paid.
     */
    public function dueAlerts(?Carbon $today = null): int
    {
        $day = ($today ?? Carbon::today(Settings::timezone()))->toDateString();
        $count = 0;

        Booking::query()->overdue()->with('creator')->chunkById(100, function ($bookings) use ($day, &$count): void {
            foreach ($bookings as $booking) {
                $agent = $booking->creator;
                if ($agent === null) {
                    continue;
                }

                $key = 'due:'.$booking->id.':'.$day;
                $already = $agent->notifications()->where('data', 'like', '%"due_key":"'.$key.'"%')->exists();
                if ($already) {
                    continue;
                }

                $agent->notify(new PortalNotification(
                    PortalNotification::DUE_PAYMENT,
                    'Payment due',
                    'Call '.$booking->invoice_no.' and collect '.Money::format($booking->remaining),
                    route('sales.bookings.show', $booking->id),
                    ['booking_id' => $booking->id, 'due_key' => $key],
                ));
                $count++;
            }
        });

        return $count;
    }

    private function flightLine(Booking $booking, int $daysBefore, ?User $agent): string
    {
        return ($agent?->discordMention() ?? 'Agent').' ✈️ '.$booking->invoice_no.' · '.$booking->customer_name.' · '.$booking->route()
            .' departs in '.$daysBefore.' '.str('day')->plural($daysBefore).' ('.$booking->departure_date->format('d M Y').'). PNR '.$booking->pnr.'.';
    }
}
