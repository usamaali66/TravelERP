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
use Illuminate\Database\Eloquent\Relations\HasOne;

class Inquiry extends BaseModel
{
    use Auditable, HasFactory;

    public const SCOPE_FEATURE = 'inquiry';

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry): void {
            $inquiry->inquiry_date ??= company_today();
        });

        // The comments given when the inquiry is added (by staff or the website) become its first note.
        static::created(function (Inquiry $inquiry): void {
            if (trim((string) $inquiry->message) !== '') {
                $inquiry->notes()->create(['body' => $inquiry->message, 'user_id' => $inquiry->created_by]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InquiryStatus::class,
            'inquiry_date' => 'date',
            'departure_date' => 'date',
            'return_date' => 'date',
            'passengers_count' => 'integer',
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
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

    /** @return HasMany<InquiryNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class)->latest()->latest('id');
    }

    /**
     * The newest note, shown on the inquiry list.
     *
     * @return HasOne<InquiryNote, $this>
     */
    public function latestNote(): HasOne
    {
        return $this->hasOne(InquiryNote::class)->latestOfMany();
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

    /**
     * "London → Lagos", or empty while the route is unknown.
     */
    public function route(): string
    {
        return implode(' → ', array_filter([$this->departure, $this->destination]));
    }

    public function auditLabel(): string
    {
        return 'Inquiry: '.$this->name;
    }
}
