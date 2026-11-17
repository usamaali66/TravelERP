<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecurityDeposit extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'months_deducted' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<SecurityDepositEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(SecurityDepositEntry::class);
    }

    public function auditLabel(): string
    {
        return 'Security deposit: '.($this->user->name ?? '#'.$this->user_id);
    }
}
