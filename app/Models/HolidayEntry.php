<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HolidayEntry extends BaseModel
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<HolidayAllowance, $this> */
    public function allowance(): BelongsTo
    {
        return $this->belongsTo(HolidayAllowance::class, 'holiday_allowance_id');
    }
}
