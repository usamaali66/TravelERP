<?php

namespace App\Models;

use App\Support\Money;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingPassenger extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'position' => 'integer',
            'fare' => 'decimal:2',
            'admin_fees' => 'decimal:2',
            'additional_taxes' => 'decimal:2',
            'card_charges_deduction' => 'decimal:2',
            'payment_received_from_card' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->surname])));
    }

    public function total(): string
    {
        return Money::round(Money::add($this->fare, $this->admin_fees, $this->additional_taxes));
    }

    public function auditLabel(): string
    {
        return 'Passenger: '.$this->fullName();
    }
}
