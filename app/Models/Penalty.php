<?php

namespace App\Models;

use App\Enums\PenaltyStatus;
use App\Enums\PenaltyTarget;
use App\Support\Money;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Penalty extends BaseModel
{
    use Auditable, HasFactory, VisibleToUser;

    public const SCOPE_FEATURE = 'restriction';

    public const OWNER_COLUMN = 'user_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'relief_amount' => 'decimal:2',
            'relieved_at' => 'datetime',
            'penalty_date' => 'date',
            'applies_to' => PenaltyTarget::class,
            'status' => PenaltyStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<RestrictionRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RestrictionRule::class, 'rule_id');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /** @return BelongsTo<User, $this> */
    public function relievedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relieved_by')->withTrashed();
    }

    /**
     * What is still charged after relief.
     */
    public function netAmount(): string
    {
        return Money::round(Money::sub((string) $this->amount, (string) ($this->relief_amount ?? 0)));
    }

    public function hasRelief(): bool
    {
        return Money::isPositive((string) ($this->relief_amount ?? 0));
    }

    /** @return BelongsTo<Salary, $this> */
    public function salary(): BelongsTo
    {
        return $this->belongsTo(Salary::class, 'taken_in_salary_id');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Agent penalties (active or relieved) of one person in one month that no salary slip has taken yet.
     * Relieved ones go on the slip with their relief; cancelled ones do not.
     *
     * @param  Builder<Penalty>  $query
     */
    public function scopeDueForSalary(Builder $query, int $userId, int $year, int $month): void
    {
        $query->where('applies_to', PenaltyTarget::Agent->value)
            ->whereIn('status', [PenaltyStatus::Active->value, PenaltyStatus::Relieved->value])
            ->where('user_id', $userId)
            ->whereNull('taken_in_salary_id')
            ->whereYear('penalty_date', $year)
            ->whereMonth('penalty_date', $month);
    }

    public function auditLabel(): string
    {
        return 'Penalty: '.($this->user->name ?? 'Company').' '.$this->currency.' '.$this->amount;
    }
}
