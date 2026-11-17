<?php

namespace App\Services\Payroll;

use App\Models\SecurityDeposit;
use App\Models\SecurityDepositEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Security deposits: withheld on each slip, paid back by the Creator (oldest months cleared first).
 */
class SecurityDepositService
{
    public function account(User $user): SecurityDeposit
    {
        return SecurityDeposit::query()->firstOrCreate(['user_id' => $user->id], ['balance' => 0]);
    }

    public function payBack(SecurityDeposit $deposit, mixed $amount, ?string $note, ?User $actor, ?int $salaryId = null): SecurityDepositEntry
    {
        $amount = Money::round($amount);

        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount to pay back.']);
        }
        if (Money::compare($amount, $deposit->balance) > 0) {
            throw ValidationException::withMessages(['amount' => 'The pay-back is more than the balance ('.Money::format($deposit->balance, 'PKR', 0).').']);
        }

        return DB::transaction(function () use ($deposit, $amount, $note, $actor, $salaryId): SecurityDepositEntry {
            $left = $amount;

            // Oldest months are cleared first.
            $deposit->entries()
                ->where('kind', SecurityDepositEntry::KIND_DEDUCTION)
                ->where('is_cleared', false)
                ->orderBy('year')->orderBy('month')->orderBy('id')
                ->get()
                ->each(function (SecurityDepositEntry $entry) use (&$left): bool {
                    if (! Money::isPositive($left)) {
                        return false;
                    }
                    $open = Money::sub($entry->amount, $entry->cleared_amount);
                    $take = Money::min($open, $left);
                    $cleared = Money::round(Money::add($entry->cleared_amount, $take));
                    $entry->update(['cleared_amount' => $cleared, 'is_cleared' => Money::compare($cleared, $entry->amount) >= 0]);
                    $left = Money::sub($left, $take);

                    return true;
                });

            $deposit->update([
                'balance' => Money::round(Money::sub($deposit->balance, $amount)),
                'paid_total' => Money::round(Money::add($deposit->paid_total, $amount)),
            ]);

            return $deposit->entries()->create([
                'kind' => SecurityDepositEntry::KIND_PAYBACK,
                'salary_id' => $salaryId,
                'amount' => $amount,
                'note' => $note,
                'created_by' => $actor?->id,
            ]);
        });
    }
}
