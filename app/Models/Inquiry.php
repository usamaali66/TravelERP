<?php

namespace App\Models;

use App\Enums\DataScope;
use App\Enums\InquiryStatus;
use App\Services\Access\ScopeResolver;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inquiry extends BaseModel
{
    use Auditable, HasFactory;

    public const SCOPE_FEATURE = 'inquiry';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InquiryStatus::class,
            'assigned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by')->withTrashed();
    }

    /** @return BelongsTo<Booking, $this> */
    public function convertedBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'converted_booking_id')->withTrashed();
    }

    /** @return HasMany<FollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /**
     * Agent: only inquiries assigned to them. Team scope: the team's plus unassigned. All: everything.
     *
     * @param  Builder<Inquiry>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $scope = $user->scopeFor(self::SCOPE_FEATURE);

        if ($scope === DataScope::All) {
            return;
        }

        $ids = app(ScopeResolver::class)->userIdsForScope($user, $scope) ?? [];

        $query->where(function (Builder $inner) use ($ids, $scope): void {
            $inner->whereIn('assigned_to', $ids);

            if ($scope === DataScope::Team) {
                $inner->orWhereNull('assigned_to');
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        $scope = $user->scopeFor(self::SCOPE_FEATURE);

        if ($scope === DataScope::All) {
            return true;
        }

        if ($this->assigned_to === null) {
            return $scope === DataScope::Team;
        }

        return in_array((int) $this->assigned_to, app(ScopeResolver::class)->userIdsForScope($user, $scope) ?? [], true);
    }

    public function auditLabel(): string
    {
        return 'Inquiry: '.$this->name;
    }
}
