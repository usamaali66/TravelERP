<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityDepositEntry extends BaseModel
{
    use HasFactory;

    public const KIND_DEDUCTION = 'deduction';

    public const KIND_PAYBACK = 'payback';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'cleared_amount' => 'decimal:2',
            'is_cleared' => 'boolean',
        ];
    }

    /** @return BelongsTo<SecurityDeposit, $this> */
    public function deposit(): BelongsTo
    {
        return $this->belongsTo(SecurityDeposit::class, 'security_deposit_id');
    }
}
