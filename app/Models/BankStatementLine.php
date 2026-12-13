<?php

namespace App\Models;

use App\Enums\BankLineStatus;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankStatementLine extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_date' => 'date',
            'amount' => 'decimal:2',
            'is_withdrawal' => 'boolean',
            'status' => BankLineStatus::class,
            'matched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    /** @return BelongsTo<BankStatementImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(BankStatementImport::class, 'import_id');
    }

    /** @return HasMany<BookingPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class, 'bank_line_id');
    }

    public function isCredit(): bool
    {
        return (float) $this->amount > 0;
    }

    public function auditLabel(): string
    {
        return 'Statement line '.$this->line_date->format('d M Y').' '.$this->amount;
    }
}
