<?php

namespace App\Services\Followup;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Access\ScopeResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\DiscordAlerts;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inquiries arrive from the website or are added by staff. Here they are added, assigned and moved through their stages.
 */
class InquiryService
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly AuditLogger $audit,
        private readonly DiscordAlerts $discord,
    ) {}

    /** Inquiry details copied from the validated form. */
    private const DETAILS = ['inquiry_date', 'name', 'phone', 'email', 'departure', 'destination', 'departure_date', 'return_date', 'passengers_count', 'message'];

    /**
     * People the user may assign inquiries to: team scope = their team, all = every active user.
     * With own scope the list is empty (an agent cannot assign).
     *
     * @return Collection<int, User>
     */
    public function assignableUsers(User $user, string $feature = 'inquiry'): Collection
    {
        $scope = $user->scopeFor($feature);

        if (! $scope->reachesOthers()) {
            return collect();
        }

        $ids = $this->scopes->userIdsForScope($user, $scope);

        return User::query()->active()
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('name')
            ->get();
    }

    /**
     * An inquiry added by staff. Someone who only sees their own records gets it assigned to themselves,
     * otherwise it would disappear from their list.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Inquiry
    {
        $assignee = isset($data['assigned_to']) ? (int) $data['assigned_to'] : null;

        if (! $actor->scopeFor('inquiry')->reachesOthers()) {
            $assignee = $actor->id;
        } elseif ($assignee !== null && ! $this->assignableUsers($actor)->pluck('id')->contains($assignee)) {
            throw ValidationException::withMessages(['assigned_to' => 'You can only assign inquiries to people in your team.']);
        }

        return DB::transaction(function () use ($data, $actor, $assignee): Inquiry {
            $inquiry = Inquiry::query()->create([
                ...Arr::only($data, self::DETAILS),
                'status' => $data['status'] ?? InquiryStatus::Intake,
                'created_by' => $actor->id,
                'assigned_to' => $assignee,
                'assigned_at' => $assignee ? now() : null,
                'assigned_by' => $assignee ? $actor->id : null,
            ]);

            $this->discord->newLead($inquiry, $actor);
            $this->notifyAssignee($inquiry, $actor);

            return $inquiry;
        });
    }

    /**
     * Save the details, assignment and stage. Assigning or reassigning to someone else needs scope team / all.
     *
     * @param  array<string, mixed>  $data  validated form data
     */
    public function update(Inquiry $inquiry, array $data, User $actor): Inquiry
    {
        $newAssignee = array_key_exists('assigned_to', $data) ? ($data['assigned_to'] !== null ? (int) $data['assigned_to'] : null) : $inquiry->assigned_to;
        $changingAssignee = $newAssignee !== ($inquiry->assigned_to === null ? null : (int) $inquiry->assigned_to);

        if ($changingAssignee && ! $this->assignableUsers($actor)->pluck('id')->contains($newAssignee ?? -1) && $newAssignee !== null) {
            throw ValidationException::withMessages(['assigned_to' => 'You can only assign inquiries to people in your team.']);
        }
        if ($changingAssignee && $newAssignee === null && ! $actor->scopeFor('inquiry')->reachesOthers()) {
            throw ValidationException::withMessages(['assigned_to' => 'You cannot unassign this inquiry.']);
        }

        return DB::transaction(function () use ($inquiry, $data, $actor, $newAssignee, $changingAssignee): Inquiry {
            $old = $inquiry->assigned_to;
            $before = $inquiry->getRawOriginal();
            $status = InquiryStatus::from($data['status']);

            if ($changingAssignee) {
                $inquiry->forceFill([
                    'assigned_to' => $newAssignee,
                    'assigned_at' => $newAssignee ? now() : null,
                    'assigned_by' => $newAssignee ? $actor->id : null,
                ]);
                if ($newAssignee && $status === InquiryStatus::Intake) {
                    $status = InquiryStatus::Engaged;
                }
            }

            // Comments are kept as notes after the inquiry is added, so editing does not change them.
            $inquiry->fill(Arr::except(Arr::only($data, self::DETAILS), ['message']));
            $inquiry->status = $status;
            $changed = Arr::except($inquiry->getDirty(), ['assigned_to', 'assigned_at', 'assigned_by']);
            $inquiry->saveQuietly();

            if ($changingAssignee) {
                $this->audit->record('assigned', $inquiry, ['assigned_to' => $old], ['assigned_to' => $newAssignee]);
                $this->notifyAssignee($inquiry, $actor);
            }
            if ($changed !== []) {
                $this->audit->record('updated', $inquiry, Arr::only($before, array_keys($changed)), $changed);
            }

            return $inquiry;
        });
    }

    private function notifyAssignee(Inquiry $inquiry, User $actor): void
    {
        if ($inquiry->assigned_to === null || (int) $inquiry->assigned_to === $actor->id) {
            return;
        }

        User::query()->find($inquiry->assigned_to)?->notify(new PortalNotification(
            PortalNotification::INQUIRY_ASSIGNED,
            'New inquiry assigned',
            $inquiry->name.' was assigned to you by '.$actor->name.'.',
            route('sales.inquiries.show', $inquiry->id),
            ['inquiry_id' => $inquiry->id],
        ));
    }
}
