<?php

namespace App\Models;

use App\Enums\AdjustmentDirection;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierAdjustment extends BaseModel
{
    use Auditable, HasFactory;

    public const KINDS = [
        'refund' => 'Refund',
        'credit_note' => 'Credit note',
        'supplier_penalty' => 'Supplier penalty',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adjusted_on' => 'date',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:8',
            'amount_gbp' => 'decimal:2',
            'direction' => AdjustmentDirection::class,
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }

    public function auditLabel(): string
    {
        return 'Supplier adjustment: '.($this->supplier?->name ?? '#'.$this->supplier_id).' '.$this->currency.' '.$this->amount;
    }
}
