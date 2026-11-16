<?php

namespace App\Models;

use App\Enums\PenaltyTarget;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestrictionRule extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'applies_to' => PenaltyTarget::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Penalty, $this> */
    public function penalties(): HasMany
    {
        return $this->hasMany(Penalty::class, 'rule_id');
    }
}
