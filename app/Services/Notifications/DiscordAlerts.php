<?php

namespace App\Services\Notifications;

use App\Enums\DiscordChannel;
use App\Enums\LeaveStatus;
use App\Jobs\PostToDiscord;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\Leave;
use App\Models\Penalty;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Company events posted to their Discord channel: new leads, new files, fines, attendance, leave, follow-ups and due dates.
 * Every post is sent as soon as the action is saved (no queue worker or cron job); a rolled-back save posts nothing.
 */
class DiscordAlerts
{
    private static bool $muted = false;

    /**
     * Runs the callback without posting anything (demo data, imports).
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function muted(callable $callback): mixed
    {
        $previous = self::$muted;
        self::$muted = true;

        try {
            return $callback();
        } finally {
            self::$muted = $previous;
        }
    }

    /**
     * #new-leads: an inquiry from the website or added by staff.
     */
    public function newLead(Inquiry $inquiry, ?User $addedBy = null): void
    {
        $details = array_filter([
            $inquiry->route(),
            $inquiry->departure_date !== null ? fmt_date($inquiry->departure_date) : null,
            $inquiry->passengers_count !== null ? $inquiry->passengers_count.' '.str('passenger')->plural($inquiry->passengers_count) : null,
            $inquiry->phone,
        ]);

        $line = '🆕 **New lead** · '.$inquiry->name.($details !== [] ? ' · '.implode(' · ', $details) : '')
            .($addedBy !== null ? ' (added by '.$addedBy->name.')' : ' (website)');

        $this->post(DiscordChannel::NewLeads, $line."\n<".route('sales.inquiries.show', $inquiry->id).'>');
    }

    /**
     * #sales-team: a new file was booked.
     */
    public function newBooking(Booking $booking, User $agent): void
    {
        $this->post(DiscordChannel::SalesTeam, '✅ '.$agent->discordMention().' booked **'.$booking->invoice_no.'** · '.$booking->customer_name
            .' · '.$booking->route().' on '.fmt_date($booking->departure_date).' · '.Money::format($booking->sale_price)
            ."\n<".route('sales.bookings.show', $booking->id).'>');
    }

    /**
     * #fines: a penalty was issued (automatic late fine or added by an admin).
     */
    public function fine(Penalty $penalty): void
    {
        $penalty->loadMissing(['user', 'rule', 'booking']);
        $who = $penalty->user?->discordMention() ?? ($penalty->booking !== null ? $penalty->booking->invoice_no : $penalty->applies_to->label());

        $this->post(DiscordChannel::Fines, '💰 **Fine** · '.$who.' · '.Money::format($penalty->amount, (string) $penalty->currency, 0)
            .' · '.($penalty->rule->name ?? 'Penalty').($penalty->reason ? ' · '.$penalty->reason : ''));
    }

    /**
     * #attendance: first sign-in of the shift.
     */
    public function checkedIn(Attendance $attendance, User $user): void
    {
        $time = substr((string) $attendance->check_in, 0, 5);
        $shift = substr((string) $user->shift_start, 0, 5);

        $this->post(DiscordChannel::Attendance, $attendance->is_late
            ? '🟠 '.$user->name.' checked in **late** at '.$time.($shift !== '' ? ' (shift starts '.$shift.')' : '')
            : '🟢 '.$user->name.' checked in at '.$time);
    }

    /**
     * #attendance: first sign-out of the shift.
     */
    public function checkedOut(Attendance $attendance, User $user): void
    {
        $time = substr((string) $attendance->check_out, 0, 5);
        $shift = substr((string) $user->shift_end, 0, 5);

        $this->post(DiscordChannel::Attendance, $attendance->left_early
            ? '🔴 '.$user->name.' checked out **early** at '.$time.($shift !== '' ? ' (shift ends '.$shift.')' : '')
            : '⚪ '.$user->name.' checked out at '.$time);
    }

    /**
     * #attendance: leave added (approved straight away, or waiting for approval).
     */
    public function leaveApplied(Leave $leave): void
    {
        $leave->loadMissing('user');
        $status = $leave->status === LeaveStatus::Pending ? 'waiting for approval' : 'approved';

        $this->post(DiscordChannel::Attendance, '🏖️ **Leave** · '.$leave->user?->name.' · '.$this->leaveDates($leave)
            .' ('.$leave->days_total.' '.str('day')->plural((int) $leave->days_total).($leave->unpaid_days > 0 ? ', '.$leave->unpaid_days.' unpaid' : '').') · '.$status
            .($leave->reason ? ' · '.$leave->reason : ''));
    }

    /**
     * #attendance: a pending leave was approved or rejected.
     */
    public function leaveDecided(Leave $leave, User $decidedBy): void
    {
        $leave->loadMissing('user');
        $icon = $leave->status === LeaveStatus::Approved ? '✅' : '❌';

        $this->post(DiscordChannel::Attendance, $icon.' Leave of '.($leave->user?->discordMention() ?? 'someone').' · '.$this->leaveDates($leave)
            .' · **'.strtolower($leave->status->label()).'** by '.$decidedBy->name);
    }

    /**
     * #follow-ups: a call was scheduled or moved.
     */
    public function followUpScheduled(FollowUp $followUp, bool $moved = false): void
    {
        $this->post(DiscordChannel::FollowUps, $this->followUpMessage($followUp, '📞 **Follow-up '.($moved ? 'changed' : 'scheduled').'**'));
    }

    /**
     * #follow-ups: the callback time has arrived.
     */
    public function followUpDue(FollowUp $followUp): void
    {
        $who = $followUp->assignee?->discordMention() ?? 'Agent';

        $this->post(DiscordChannel::FollowUps, $this->followUpMessage($followUp, '⏰ '.$who.' **please call now**'));
    }

    private function followUpMessage(FollowUp $followUp, string $title): string
    {
        $followUp->loadMissing(['assignee', 'booking', 'inquiry']);
        $at = $followUp->scheduled_at->copy()->timezone(Settings::timezone());

        return implode("\n", [
            $title.' · '.$followUp->type->label(),
            'Passenger: '.$followUp->customerName(),
            'Contact number: '.($followUp->customerPhone() ?: 'not recorded'),
            'Agent: '.$this->agentName($followUp->assignee),
            'Follow-up date: '.$at->format('d M Y'),
            'Callback time: '.$at->format('H:i'),
            '<'.match (true) {
                $followUp->booking_id !== null => route('sales.bookings.show', $followUp->booking_id),
                $followUp->inquiry_id !== null => route('sales.inquiries.show', $followUp->inquiry_id),
                default => route('sales.followups.index'),
            }.'>',
        ]);
    }

    /** The agent by name, plus the ping when their Discord handle is known. */
    private function agentName(?User $agent): string
    {
        if ($agent === null) {
            return 'Unassigned';
        }

        return $agent->discordMention() === $agent->name ? $agent->name : $agent->name.' '.$agent->discordMention();
    }

    /** The most overdue files listed in one day; the portal shows the rest. */
    private const OVERDUE_LINES = 40;

    /**
     * #due-date: an agent set or changed the date a balance has to be paid by.
     */
    public function paymentDueDateSet(Booking $booking, bool $moved = false): void
    {
        $this->post(DiscordChannel::DueDate, $this->dueMessage($booking, '📅 **Due date '.($moved ? 'changed' : 'set').'**'));
    }

    /**
     * #due-date: the date has arrived and the balance is still open.
     */
    public function paymentDueToday(Booking $booking): void
    {
        $who = $booking->creator?->discordMention() ?? 'Agent';

        $this->post(DiscordChannel::DueDate, $this->dueMessage($booking, '🔔 '.$who.' **collect this payment today**'));
    }

    /**
     * #due-date: everything still unpaid after its date, oldest first, once a day.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public function overduePayments(Collection $bookings, Carbon $today): void
    {
        $lines = $bookings->take(self::OVERDUE_LINES)->map(fn (Booking $booking): string => '• '.$booking->invoice_no.' · '.$booking->customer_name
            .' · '.($booking->phone ?: 'no number').' · **'.Money::format($booking->remaining).'** · due '.fmt_date($booking->due_date)
            .' ('.$this->daysLate($booking, $today).') · '.($booking->creator?->discordMention() ?? 'no agent'));

        if ($bookings->count() > self::OVERDUE_LINES) {
            $lines->push('…and '.($bookings->count() - self::OVERDUE_LINES).' more: <'.route('sales.bookings.index', ['list' => 'view', 'overdue' => 1]).'>');
        }

        // Discord takes 2000 characters a message, so a long list goes in parts.
        $message = '⚠️ **Overdue payments: '.$bookings->count().' · '.Money::format($bookings->sum('remaining')).' still to collect**';
        foreach ($lines as $line) {
            if (mb_strlen($message."\n".$line) > 1900) {
                $this->post(DiscordChannel::DueDate, $message);
                $message = $line;

                continue;
            }
            $message .= "\n".$line;
        }
        $this->post(DiscordChannel::DueDate, $message);
    }

    private function daysLate(Booking $booking, Carbon $today): string
    {
        $days = (int) Carbon::parse($booking->due_date->toDateString())->diffInDays($today->toDateString());

        return $days.' '.str('day')->plural($days).' late';
    }

    private function dueMessage(Booking $booking, string $title): string
    {
        $booking->loadMissing(['creator', 'passengers']);
        $others = $booking->passengers->count() - 1;

        return implode("\n", [
            $title,
            'Passenger: '.$booking->customer_name.($others > 0 ? ' (+'.$others.' more)' : ''),
            'Contact number: '.($booking->phone ?: 'not recorded'),
            'Booking reference: '.$booking->invoice_no.($booking->pnr ? ' · PNR '.$booking->pnr : ''),
            'Outstanding: '.Money::format($booking->remaining),
            'Due date: '.fmt_date($booking->due_date),
            'Agent: '.$this->agentName($booking->creator),
            '<'.route('sales.bookings.show', $booking->id).'>',
        ]);
    }

    public function post(DiscordChannel $channel, string $message): void
    {
        if (self::$muted) {
            return;
        }

        PostToDiscord::now($channel, $message);
    }

    private function leaveDates(Leave $leave): string
    {
        return $leave->from_date->equalTo($leave->to_date)
            ? fmt_date($leave->from_date)
            : fmt_date($leave->from_date).' – '.fmt_date($leave->to_date);
    }
}
