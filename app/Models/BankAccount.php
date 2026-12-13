<?php

namespace App\Models;

use App\Support\Money;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'opening_balance' => 'decimal:2'];
    }

    /** @return HasMany<BankStatementLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    /** @return HasMany<BankStatementImport, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(BankStatementImport::class);
    }

    /**
     * Money in and money out across all statement lines, for balance().
     *
     * @param  Builder<BankAccount>  $query
     */
    public function scopeWithTotals(Builder $query): void
    {
        $query->withSum(['lines as money_in' => fn (Builder $lines) => $lines->where('amount', '>', 0)], 'amount')
            ->withSum(['lines as money_out' => fn (Builder $lines) => $lines->where('amount', '<', 0)], 'amount');
    }

    /**
     * What the account holds: opening balance, plus money in, less money out. Load with withTotals().
     */
    public function balance(): string
    {
        return Money::round(Money::add((string) $this->opening_balance, (string) ($this->money_in ?? 0), (string) ($this->money_out ?? 0)));
    }

    public function label(): string
    {
        return $this->name.($this->last4 ? ' ••'.$this->last4 : '').' ('.$this->currency.')';
    }
}
