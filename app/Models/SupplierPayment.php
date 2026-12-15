<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SupplierPayment extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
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

    /**
     * The statement line that took the money out of a bank account, when it was paid from Bank reconciliation.
     *
     * @return BelongsTo<BankStatementLine, $this>
     */
    public function bankLine(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'bank_line_id');
    }

    /** @return BelongsToMany<Booking, $this> */
    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'supplier_payment_booking')->withTrashed();
    }

    public function auditLabel(): string
    {
        return 'Supplier payment: '.($this->supplier->name ?? '#'.$this->supplier_id).' '.$this->currency.' '.$this->amount;
    }
}
