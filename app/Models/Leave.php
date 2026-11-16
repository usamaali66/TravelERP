<?php

namespace App\Models;

use App\Enums\LeaveStatus;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Leave extends BaseModel
{
    use Auditable, HasFactory, VisibleToUser;

    public const SCOPE_FEATURE = 'leave';

    public const OWNER_COLUMN = 'user_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'status' => LeaveStatus::class,
            'days_total' => 'integer',
            'planned_days' => 'integer',
            'emergency_days' => 'integer',
            'unpaid_days' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<LeaveDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(LeaveDay::class)->orderBy('date');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return 'Leave: '.($this->user?->name ?? '#'.$this->user_id).' '.$this->from_date?->format('d M Y');
    }
}
