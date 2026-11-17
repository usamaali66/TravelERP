<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveDay extends BaseModel
{
    use HasFactory;

    public const BUCKET_PLANNED = 'planned';

    public const BUCKET_EMERGENCY = 'emergency';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'is_paid' => 'boolean'];
    }

    /** @return BelongsTo<Leave, $this> */
    public function leave(): BelongsTo
    {
        return $this->belongsTo(Leave::class);
    }
}
