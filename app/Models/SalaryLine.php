<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryLine extends BaseModel
{
    public const IN = 'in';

    public const OUT = 'out';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'meta' => 'array', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Salary, $this> */
    public function salary(): BelongsTo
    {
        return $this->belongsTo(Salary::class);
    }
}
