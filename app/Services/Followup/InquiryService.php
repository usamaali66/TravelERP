<?php

namespace App\Services\Followup;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Access\ScopeResolver;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inquiries arrive through the public API only. Here they are assigned and moved through statuses.
 */
class InquiryService
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly AuditLogger $audit,
    ) {}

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
     * Save assignment and status. Assigning or reassigning to someone else needs scope team / all.
     *
     * @param  array{assigned_to?: ?int, status: string}  $data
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
            $oldStatus = $inquiry->status?->value;
            $status = InquiryStatus::from($data['status']);

            if ($changingAssignee) {
                $inquiry->forceFill([
                    'assigned_to' => $newAssignee,
                    'assigned_at' => $newAssignee ? now() : null,
                    'assigned_by' => $newAssignee ? $actor->id : null,
                ]);
                if ($newAssignee && $status === InquiryStatus::New) {
                    $status = InquiryStatus::InProgress;
                }
            }

            $inquiry->status = $status;
            $inquiry->saveQuietly();

            if ($changingAssignee) {
                $this->audit->record('assigned', $inquiry, ['assigned_to' => $old], ['assigned_to' => $newAssignee]);

                if ($newAssignee && $newAssignee !== $actor->id) {
                    User::query()->find($newAssignee)?->notify(new PortalNotification(
                        PortalNotification::INQUIRY_ASSIGNED,
                        'New inquiry assigned',
                        $inquiry->name.' was assigned to you by '.$actor->name.'.',
                        route('sales.inquiries.show', $inquiry->id),
                        ['inquiry_id' => $inquiry->id],
                    ));
                }
            } else {
                $this->audit->record('updated', $inquiry, ['status' => $oldStatus], ['status' => $status->value]);
            }

            return $inquiry;
        });
    }
}
