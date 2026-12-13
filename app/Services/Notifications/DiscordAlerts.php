<?php

namespace App\Services\Notifications;

use App\Enums\DiscordChannel;
use App\Enums\LeaveStatus;
use App\Jobs\PostToDiscord;
use App\Models\Attendance;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\Leave;
use App\Models\Penalty;
use App\Models\User;
use App\Support\Money;

/**
 * Company events posted to their Discord channel: new leads, new files, fines, attendance and leave.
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
