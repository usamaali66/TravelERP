<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends BaseModel
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'planned_total' => 'integer',
            'planned_used' => 'integer',
            'emergency_total' => 'integer',
            'emergency_used' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plannedLeft(): int
    {
        return max(0, $this->planned_total - $this->planned_used);
    }

    public function emergencyLeft(): int
    {
        return max(0, $this->emergency_total - $this->emergency_used);
    }
}
