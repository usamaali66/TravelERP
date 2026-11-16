<?php

namespace App\Models;

use App\Enums\AdvanceStatus;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Advance extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'monthly_repayment' => 'decimal:2',
            'balance_remaining' => 'decimal:2',
            'given_on' => 'date',
            'status' => AdvanceStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<AdvanceRepayment, $this> */
    public function repayments(): HasMany
    {
        return $this->hasMany(AdvanceRepayment::class);
    }

    public function isOpen(): bool
    {
        return $this->status === AdvanceStatus::Open;
    }

    public function auditLabel(): string
    {
        return 'Advance: '.($this->user?->name ?? '#'.$this->user_id);
    }
}
