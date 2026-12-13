<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A saved salary slip. Immutable: it can only be deleted (which reverses its effects) and regenerated.
 */
class Salary extends BaseModel
{
    use Auditable, HasFactory, VisibleToUser;

    public const SCOPE_FEATURE = 'team_salary';

    public const OWNER_COLUMN = 'user_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'working_days' => 'integer',
            'basic_salary' => 'decimal:2',
            'daily_rate' => 'decimal:2',
            'total_profit_gbp' => 'decimal:2',
            'bonus_threshold_reached' => 'boolean',
            'total_in' => 'decimal:2',
            'total_out' => 'decimal:2',
            'net_pkr' => 'decimal:2',
            'net_gbp' => 'decimal:2',
            'pkr_rate_used' => 'decimal:8',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Salary slips are immutable. Delete the slip and generate it again.');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<SalaryLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalaryLine::class)->orderBy('sort');
    }

    public function line(string $code): ?SalaryLine
    {
        return $this->lines->firstWhere('code', $code);
    }

    public function amountOf(string $code): string
    {
        return (string) ($this->line($code)->amount ?? '0.00');
    }

    public function periodLabel(): string
    {
        return Carbon::create($this->year, $this->month, 1)->format('F Y');
    }

    /**
     * The original (legal) name printed on the slip; people without one are printed under their portal name.
     */
    public function employeeName(): string
    {
        return (string) ($this->user?->legal_name ?: $this->user?->name);
    }

    public function auditLabel(): string
    {
        return 'Salary slip: '.($this->user->name ?? '#'.$this->user_id).' '.$this->periodLabel();
    }
}
