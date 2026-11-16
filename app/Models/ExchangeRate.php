<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * "1 unit of the currency = rate_to_gbp GBP", typed by hand.
 * Rows are never overwritten: a correction is a new row.
 */
class ExchangeRate extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_to_gbp' => 'decimal:8',
            'effective_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Exchange rates are never edited. Add a new rate instead.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return 'Rate '.$this->currency_code.' '.$this->effective_date?->format('d M Y');
    }
}
