<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ticket cost owed to a supplier that is not on a booking. Paid once a supplier payment covers it.
 */
class SupplierCost extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_date' => 'date',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:8',
            'amount_gbp' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<SupplierPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }

    public function isPaid(): bool
    {
        return $this->supplier_payment_id !== null;
    }

    public function auditLabel(): string
    {
        return 'Ticket cost: '.($this->supplier->name ?? '#'.$this->supplier_id).' '.$this->ticket_ref.' '.$this->currency.' '.$this->amount;
    }
}
