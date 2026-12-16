<?php

namespace App\Services\Followup;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\DiscordAlerts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Follow-up calls. Status (green / yellow / red) is computed from completed_at and scheduled_at.
 */
class FollowUpService
{
    public function __construct(
        private readonly InquiryService $inquiries,
        private readonly AuditLogger $audit,
        private readonly DiscordAlerts $discord,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): FollowUp
    {
        $assignee = (int) ($data['assigned_to'] ?? $actor->id);
        $this->guardAssignee($assignee, $actor);

        $followUp = FollowUp::query()->create([
            'inquiry_id' => $data['inquiry_id'] ?? null,
            'booking_id' => $data['booking_id'] ?? null,
            'type' => $data['type'],
            'passenger_name' => $data['passenger_name'] ?? null,
            'passenger_phone' => $data['passenger_phone'] ?? null,
            'assigned_to' => $assignee,
            'scheduled_at' => $data['scheduled_at'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        $this->notifyAssignee($followUp, $actor);
        $this->discord->followUpScheduled($followUp);

        return $followUp;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FollowUp $followUp, array $data, User $actor): FollowUp
    {
        $assignee = (int) ($data['assigned_to'] ?? $followUp->assigned_to);
        $reassigned = $assignee !== (int) $followUp->assigned_to;

        if ($reassigned) {
            $this->guardAssignee($assignee, $actor);
        }

        $moved = isset($data['scheduled_at']) && ! Carbon::parse($data['scheduled_at'])->equalTo($followUp->scheduled_at);

        return DB::transaction(function () use ($followUp, $data, $actor, $assignee, $reassigned, $moved): FollowUp {
            $old = $followUp->assigned_to;
            $followUp->update([
                'type' => $data['type'] ?? $followUp->type,
                'passenger_name' => array_key_exists('passenger_name', $data) ? $data['passenger_name'] : $followUp->passenger_name,
                'passenger_phone' => array_key_exists('passenger_phone', $data) ? $data['passenger_phone'] : $followUp->passenger_phone,
                'assigned_to' => $assignee,
                'scheduled_at' => $data['scheduled_at'] ?? $followUp->scheduled_at,
                'notes' => $data['notes'] ?? $followUp->notes,
                // A new time resets the overdue alert.
                'overdue_notified_at' => isset($data['scheduled_at']) ? null : $followUp->overdue_notified_at,
                'reminded_at' => $moved ? null : $followUp->reminded_at,
            ]);

            if ($reassigned) {
                $this->audit->record('assigned', $followUp, ['assigned_to' => $old], ['assigned_to' => $assignee]);
                $this->notifyAssignee($followUp, $actor);
            }
            if (($moved || $reassigned) && $followUp->completed_at === null) {
                $this->discord->followUpScheduled($followUp->unsetRelation('assignee'), moved: true);
            }

            return $followUp;
        });
    }

    public function complete(FollowUp $followUp, User $actor, ?string $outcome, ?string $notes): FollowUp
    {
        if ($followUp->completed_at !== null) {
            throw ValidationException::withMessages(['followup' => 'This follow-up is already completed.']);
        }

        $followUp->update([
            'completed_at' => now(),
            'completed_by' => $actor->id,
            'outcome' => $outcome,
            'notes' => trim(($followUp->notes ? $followUp->notes."\n" : '').($notes ?? '')) ?: null,
        ]);

        return $followUp;
    }

    /**
     * Notify the agent (and their TL / TM) once when a follow-up turns red.
     *
     * @return int number of follow-ups flagged
     */
    public function flagOverdue(): int
    {
        $count = 0;

        FollowUp::query()
            ->withStatus(FollowUpStatus::Red)
            ->whereNull('overdue_notified_at')
            ->with(['assignee.manager', 'inquiry', 'booking'])
            ->chunkById(100, function ($followUps) use (&$count): void {
                foreach ($followUps as $followUp) {
                    $recipients = collect([$followUp->assignee, $followUp->assignee?->manager])->filter()->unique('id');
                    foreach ($recipients as $recipient) {
                        $recipient->notify(new PortalNotification(
                            PortalNotification::FOLLOWUP_OVERDUE,
                            'Follow-up overdue',
                            $followUp->type->label().' for '.$followUp->subject().' was due '.fmt_datetime($followUp->scheduled_at).' ('.$followUp->assignee?->name.').',
                            route('sales.followups.edit', $followUp->id),
                            ['follow_up_id' => $followUp->id],
                            // One Discord post per follow-up (it names the agent), not one per recipient.
                            postToDiscord: $recipient->id === $recipients->first()->id,
                        ));
                    }
                    $followUp->forceFill(['overdue_notified_at' => now()])->saveQuietly();
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Post "please call now" for every open follow-up whose time has arrived. Once each; calls more than a day
     * old are left to the overdue flag, so switching the scheduler on never floods the channel.
     *
     * @return int number of reminders posted
     */
    public function remindDue(): int
    {
        $count = 0;

        FollowUp::query()
            ->whereNull('completed_at')
            ->whereNull('reminded_at')
            ->where('scheduled_at', '<=', now())
            ->where('scheduled_at', '>', now()->subDay())
            ->with(['assignee', 'inquiry', 'booking'])
            ->chunkById(100, function ($followUps) use (&$count): void {
                foreach ($followUps as $followUp) {
                    // Claimed first, so two runs at the same moment post once.
                    if (FollowUp::query()->whereKey($followUp->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                        $this->discord->followUpDue($followUp);
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function guardAssignee(int $assignee, User $actor): void
    {
        if ($assignee === $actor->id) {
            return;
        }

        if (! $this->inquiries->assignableUsers($actor, 'followup')->pluck('id')->contains($assignee)) {
            throw ValidationException::withMessages(['assigned_to' => 'You can only assign follow-ups to people in your team.']);
        }
    }

    private function notifyAssignee(FollowUp $followUp, User $actor): void
    {
        if ((int) $followUp->assigned_to === $actor->id) {
            return;
        }

        $followUp->assignee?->notify(new PortalNotification(
            PortalNotification::FOLLOWUP_ASSIGNED,
            'Follow-up assigned',
            $followUp->type->label().' for '.$followUp->subject().' on '.fmt_datetime($followUp->scheduled_at).'.',
            route('sales.followups.edit', $followUp->id),
            ['follow_up_id' => $followUp->id],
        ));
    }
}
