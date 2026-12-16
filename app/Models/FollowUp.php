<?php

namespace App\Models;

use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Support\Settings;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends BaseModel
{
    use Auditable, HasFactory, VisibleToUser;

    public const SCOPE_FEATURE = 'followup';

    public const OWNER_COLUMN = 'assigned_to';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FollowUpType::class,
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    /**
     * Green = completed, Yellow = scheduled now or later, Red = scheduled in the past and not done.
     * Computed here and nowhere else; never stored.
     */
    public function status(): FollowUpStatus
    {
        if ($this->completed_at !== null) {
            return FollowUpStatus::Green;
        }

        return $this->scheduled_at->lt(now())
            ? FollowUpStatus::Red
            : FollowUpStatus::Yellow;
    }

    /**
     * @param  Builder<FollowUp>  $query
     */
    public function scopeWithStatus(Builder $query, FollowUpStatus|string $status): void
    {
        $status = $status instanceof FollowUpStatus ? $status : FollowUpStatus::from($status);

        match ($status) {
            FollowUpStatus::Green => $query->whereNotNull('completed_at')
                ->where('completed_at', '>=', now()->subDays(Settings::int('followup_green_days', 7))),
            FollowUpStatus::Yellow => $query->whereNull('completed_at')->where('scheduled_at', '>=', now()),
            FollowUpStatus::Red => $query->whereNull('completed_at')->where('scheduled_at', '<', now()),
        };
    }

    /** The passenger recorded on the follow-up, else the customer of its booking or inquiry. */
    public function customerName(): string
    {
        return (string) ($this->passenger_name ?: ($this->booking->customer_name ?? $this->inquiry->name ?? '—'));
    }

    public function customerPhone(): string
    {
        return (string) ($this->passenger_phone ?: ($this->booking->phone ?? $this->inquiry->phone ?? ''));
    }

    public function subject(): string
    {
        if ($this->booking_id !== null) {
            return (string) ($this->booking->invoice_no ?? 'Booking');
        }

        return (string) ($this->inquiry->name ?? 'Inquiry');
    }

    public function auditLabel(): string
    {
        return 'Follow-up: '.$this->subject();
    }
}
