<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class BookingPayment extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'paid_at' => 'date',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:8',
            'amount_gbp' => 'decimal:2',
        ];
    }

    /**
     * Receipt files (PDF, image or Word) uploaded with the payment.
     *
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    /** @return BelongsTo<BankStatementLine, $this> */
    public function bankLine(): BelongsTo
    {
        return $this->belongsTo(BankStatementLine::class, 'bank_line_id');
    }

    public function isMatched(): bool
    {
        return $this->bank_line_id !== null;
    }

    public function auditLabel(): string
    {
        return 'Payment '.$this->currency.' '.$this->amount;
    }
}
