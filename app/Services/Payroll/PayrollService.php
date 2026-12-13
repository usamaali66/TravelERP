<?php

namespace App\Services\Payroll;

use App\Enums\AdvanceStatus;
use App\Enums\BookingStage;
use App\Models\Advance;
use App\Models\AdvanceRepayment;
use App\Models\Booking;
use App\Models\HolidayAllowance;
use App\Models\HolidayEntry;
use App\Models\Penalty;
use App\Models\Salary;
use App\Models\SalaryLine;
use App\Models\SecurityDepositEntry;
use App\Models\User;
use App\Services\Currency\CurrencyService;
use App\Services\Currency\RateService;
use App\Services\Leave\AttendanceService;
use App\Services\Leave\LeaveService;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The salary slip (PKR). One class, every rule:
 *
 *   daily rate   = basic ÷ working days
 *   half days    = basic ÷ (working days × 2) × half days
 *   lates        = floor(lates ÷ lates_per_day) × daily rate, only while late fines are off (late_fine_amount_pkr = 0);
 *                  otherwise every late arrival is a fine (LateFineService) and is deducted with the fines
 *   fines        = the month's agent fines (active or relieved); fine relief given by the admin is added back
 *   unpaid days  = daily rate × days (typed) and daily rate × unpaid leave days
 *   profit bonus = setting amount, added only when ticked and the month's profit reached the threshold
 *   net          = total in − total out
 */
class PayrollService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly LeaveService $leaves,
        private readonly CurrencyService $currency,
        private readonly RateService $rates,
        private readonly SecurityDepositService $deposits,
    ) {}

    /**
     * Pure arithmetic of a slip from its inputs (unit-tested with the 47,500 example).
     *
     * @param  array<string, mixed>  $in
     * @return array{daily_rate: string, lines: list<array{kind: string, code: string, label: string, amount: string, meta?: array<string, mixed>}>, total_in: string, total_out: string, net: string}
     */
    public function calculate(array $in): array
    {
        $basic = Money::normalize($in['basic_salary'] ?? 0);
        $workingDays = max(1, (int) ($in['working_days'] ?? 26));
        $daily = Money::div($basic, (string) $workingDays);
        $latesPerDay = max(1, (int) ($in['lates_per_day'] ?? 3));
        $lateDays = ($in['late_day_deduction'] ?? true) ? intdiv(max(0, (int) ($in['lates'] ?? 0)), $latesPerDay) : 0;

        $lines = [];
        $add = function (string $kind, string $code, string $label, mixed $amount, array $meta = []) use (&$lines): void {
            $amount = Money::round($amount);
            if (Money::isZero($amount) && ! in_array($code, ['basic'], true)) {
                return;
            }
            $lines[] = ['kind' => $kind, 'code' => $code, 'label' => $label, 'amount' => $amount, 'meta' => $meta];
        };

        $add(SalaryLine::IN, 'basic', 'Basic salary', $basic);
        $add(SalaryLine::IN, 'commission', 'Commission', $in['commission'] ?? 0);
        if (! empty($in['add_profit_bonus']) && ! empty($in['bonus_reached'])) {
            $add(SalaryLine::IN, 'profit_bonus', 'Profit bonus', $in['profit_bonus_amount'] ?? 0);
        }
        $add(SalaryLine::IN, 'other_bonus', 'Other bonus', $in['other_bonus'] ?? 0);
        $holidayDays = Money::normalize($in['holiday_payout_days'] ?? 0);
        $add(SalaryLine::IN, 'holiday_payout', 'Holiday payout', Money::mul($daily, $holidayDays), ['days' => $holidayDays]);
        $add(SalaryLine::IN, 'security_payback', 'Security paid back', $in['security_payback'] ?? 0);
        $add(SalaryLine::IN, 'fine_relief', 'Fine relief', $in['fine_relief'] ?? 0);

        $unpaid = (int) ($in['unpaid_days'] ?? 0);
        $add(SalaryLine::OUT, 'unpaid_days', 'Unpaid (absent) days', Money::mul($daily, (string) $unpaid), ['days' => $unpaid]);
        $half = (int) ($in['half_days'] ?? 0);
        $add(SalaryLine::OUT, 'half_days', 'Half days', Money::mul(Money::div($basic, (string) ($workingDays * 2)), (string) $half), ['days' => $half]);
        $add(SalaryLine::OUT, 'lates', 'Late arrivals', Money::mul($daily, (string) $lateDays), ['lates' => (int) ($in['lates'] ?? 0), 'days' => $lateDays]);
        $leaveDays = (int) ($in['unpaid_leave_days'] ?? 0);
        $add(SalaryLine::OUT, 'unpaid_leave', 'Unpaid leave days', Money::mul($daily, (string) $leaveDays), ['days' => $leaveDays]);
        $add(SalaryLine::OUT, 'fines', 'Fines and penalties', $in['fines'] ?? 0);
        $add(SalaryLine::OUT, 'advance', 'Advance repayment', $in['advance'] ?? 0);
        $add(SalaryLine::OUT, 'security', 'Security withheld', $in['security'] ?? 0);

        $totalIn = Money::add(...array_column(array_filter($lines, fn ($l) => $l['kind'] === SalaryLine::IN), 'amount'));
        $totalOut = Money::add('0', ...array_column(array_filter($lines, fn ($l) => $l['kind'] === SalaryLine::OUT), 'amount'));

        return [
            'daily_rate' => Money::round($daily),
            'lines' => $lines,
            'total_in' => Money::round($totalIn),
            'total_out' => Money::round($totalOut),
            'net' => Money::round(Money::sub($totalIn, $totalOut)),
        ];
    }

    /**
     * Everything the slip screen shows, with the automatic figures filled in and the admin's typed values applied.
     *
     * @param  array<string, mixed>  $typed
     * @return array<string, mixed>
     */
    public function preview(User $user, int $year, int $month, array $typed = []): array
    {
        $profit = $this->monthProfit($user, $year, $month);
        $threshold = Settings::get('profit_bonus_threshold_gbp', '500');
        $bonusReached = Money::compare($profit, $threshold) >= 0;
        $advance = $this->openAdvance($user);
        $penalties = Penalty::query()->dueForSalary($user->id, $year, $month)->get();
        $allowance = HolidayAllowance::query()->where(['user_id' => $user->id, 'year' => $year])->first();
        $deposit = $this->deposits->account($user);
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $fines = '0';
        $relief = '0';
        $fineWarnings = [];
        foreach ($penalties as $penalty) {
            $pkr = $this->currency->convert($penalty->amount, $penalty->currency, 'PKR', $penalty->penalty_date);
            $reliefPkr = $penalty->hasRelief() ? $this->currency->convert($penalty->relief_amount, $penalty->currency, 'PKR', $penalty->penalty_date) : '0';
            if ($pkr === null || $reliefPkr === null) {
                $fineWarnings[] = 'No exchange rate to convert the '.$penalty->currency.' penalty of '.fmt_date($penalty->penalty_date).'.';

                continue;
            }
            $fines = Money::add($fines, $pkr);
            $relief = Money::add($relief, $reliefPkr);
        }
        $includeFines = (bool) ($typed['include_penalties'] ?? true);

        $inputs = [
            'basic_salary' => (string) $user->basic_salary,
            'working_days' => (int) ($typed['working_days'] ?? Settings::int('working_days_per_month', 26)),
            'lates_per_day' => Settings::int('lates_per_day', 3),
            'late_day_deduction' => ! LateFineService::enabled(),
            'lates' => (int) ($typed['lates'] ?? $this->attendance->latesInMonth($user->id, $year, $month)),
            'unpaid_days' => (int) ($typed['unpaid_days'] ?? 0),
            'half_days' => (int) ($typed['half_days'] ?? 0),
            'unpaid_leave_days' => $this->leaves->unpaidDaysInMonth($user->id, $year, $month),
            'commission' => $typed['commission'] ?? 0,
            'other_bonus' => $typed['other_bonus'] ?? 0,
            'add_profit_bonus' => (bool) ($typed['add_profit_bonus'] ?? false),
            'bonus_reached' => $bonusReached,
            'profit_bonus_amount' => Settings::get('profit_bonus_amount_pkr', '10000'),
            'holiday_payout_days' => min((float) ($typed['holiday_payout_days'] ?? 0), (float) ($allowance->remaining_days ?? 0)),
            'security_payback' => Money::min($typed['security_payback'] ?? 0, $deposit->balance),
            'fines' => $includeFines ? $fines : '0',
            'fine_relief' => $includeFines ? $relief : '0',
            'advance' => $advance ? Money::min($advance->monthly_repayment, $advance->balance_remaining) : '0',
            'security' => (string) $user->security_amount,
        ];

        $result = $this->calculate($inputs);
        $rate = $this->rates->find('PKR', $monthEnd);

        return [
            ...$result,
            'inputs' => $inputs,
            'profit' => $profit,
            'threshold' => Money::round($threshold),
            'bonus_reached' => $bonusReached,
            'advance' => $advance,
            'penalties' => $penalties,
            'fines_total' => Money::round($fines),
            'fine_relief_total' => Money::round($relief),
            'late_fine_amount' => LateFineService::enabled() ? LateFineService::amount() : null,
            'allowance' => $allowance,
            'deposit' => $deposit,
            'pkr_rate' => $rate,
            'net_gbp' => $rate === null ? null : Money::round(Money::mul($result['net'], $rate)),
            'warnings' => [
                ...$fineWarnings,
                ...($rate === null ? ['No PKR exchange rate on or before '.fmt_date($monthEnd).'. Net GBP will be left empty.'] : []),
            ],
        ];
    }

    /**
     * Save the slip and apply its effects in one transaction. One slip per employee per month.
     *
     * @param  array<string, mixed>  $typed
     */
    public function save(User $user, int $year, int $month, array $typed, User $actor): Salary
    {
        if (Salary::query()->where(['user_id' => $user->id, 'year' => $year, 'month' => $month])->exists()) {
            throw ValidationException::withMessages(['month' => 'A slip for '.$user->name.' for '.Carbon::create($year, $month, 1)->format('F Y').' already exists. Delete it first to generate it again.']);
        }

        return DB::transaction(function () use ($user, $year, $month, $typed, $actor): Salary {
            $p = $this->preview($user, $year, $month, $typed);

            $salary = Salary::query()->create([
                'user_id' => $user->id,
                'year' => $year,
                'month' => $month,
                'basic_salary' => Money::round($user->basic_salary),
                'working_days' => $p['inputs']['working_days'],
                'daily_rate' => $p['daily_rate'],
                'total_profit_gbp' => $p['profit'],
                'bonus_threshold_reached' => $p['bonus_reached'],
                'total_in' => $p['total_in'],
                'total_out' => $p['total_out'],
                'net_pkr' => $p['net'],
                'net_gbp' => $p['net_gbp'],
                'pkr_rate_used' => $p['pkr_rate'],
                'generated_by' => $actor->id,
            ]);

            foreach ($p['lines'] as $i => $line) {
                $salary->lines()->create([...$line, 'sort' => $i]);
            }

            $amounts = collect($p['lines'])->pluck('amount', 'code');

            // Security withheld.
            if (isset($amounts['security'])) {
                $p['deposit']->entries()->create([
                    'kind' => SecurityDepositEntry::KIND_DEDUCTION, 'salary_id' => $salary->id, 'year' => $year, 'month' => $month,
                    'amount' => $amounts['security'], 'created_by' => $actor->id,
                ]);
                $p['deposit']->update([
                    'balance' => Money::round(Money::add($p['deposit']->balance, $amounts['security'])),
                    'months_deducted' => $p['deposit']->months_deducted + 1,
                ]);
            }

            // Security paid back.
            if (isset($amounts['security_payback'])) {
                $this->deposits->payBack($p['deposit']->fresh(), $amounts['security_payback'], 'Paid back on the '.$salary->periodLabel().' slip', $actor, $salary->id);
            }

            // Advance repayment, taken once (unique advance + salary).
            if (isset($amounts['advance']) && $p['advance'] !== null) {
                $p['advance']->repayments()->create(['salary_id' => $salary->id, 'amount' => $amounts['advance'], 'paid_on' => Carbon::create($year, $month, 1)->endOfMonth()->toDateString()]);
                $left = Money::round(Money::sub($p['advance']->balance_remaining, $amounts['advance']));
                $p['advance']->update(['balance_remaining' => $left, 'status' => Money::isPositive($left) ? AdvanceStatus::Open : AdvanceStatus::Closed]);
            }

            // Holiday payout.
            if (isset($amounts['holiday_payout']) && $p['allowance'] !== null) {
                $days = $p['inputs']['holiday_payout_days'];
                $p['allowance']->entries()->create(['salary_id' => $salary->id, 'year' => $year, 'month' => $month, 'days' => $days, 'amount' => $amounts['holiday_payout']]);
                $p['allowance']->update(['remaining_days' => Money::round(Money::sub($p['allowance']->remaining_days, (string) $days))]);
            }

            // Penalties included on this slip.
            if (isset($amounts['fines'])) {
                Penalty::query()->whereIn('id', $p['penalties']->pluck('id'))->update(['taken_in_salary_id' => $salary->id]);
            }

            return $salary;
        });
    }

    /**
     * Delete a slip and reverse everything it did, so it can be generated again.
     */
    public function delete(Salary $salary): void
    {
        DB::transaction(function () use ($salary): void {
            $deposit = $this->deposits->account($salary->user);

            // Undo pay-backs made on this slip (re-open the cleared months).
            foreach ($deposit->entries()->where('salary_id', $salary->id)->where('kind', SecurityDepositEntry::KIND_PAYBACK)->get() as $payback) {
                $deposit->update([
                    'balance' => Money::round(Money::add($deposit->balance, $payback->amount)),
                    'paid_total' => Money::round(Money::sub($deposit->paid_total, $payback->amount)),
                ]);
                $left = (string) $payback->amount;
                $deposit->entries()->where('kind', SecurityDepositEntry::KIND_DEDUCTION)->where('cleared_amount', '>', 0)
                    ->orderByDesc('year')->orderByDesc('month')->orderByDesc('id')->get()
                    ->each(function (SecurityDepositEntry $entry) use (&$left): bool {
                        if (! Money::isPositive($left)) {
                            return false;
                        }
                        $take = Money::min($entry->cleared_amount, $left);
                        $entry->update(['cleared_amount' => Money::round(Money::sub($entry->cleared_amount, $take)), 'is_cleared' => false]);
                        $left = Money::sub($left, $take);

                        return true;
                    });
                $payback->delete();
            }

            // Undo the deduction.
            foreach ($deposit->entries()->where('salary_id', $salary->id)->where('kind', SecurityDepositEntry::KIND_DEDUCTION)->get() as $entry) {
                $deposit->refresh()->update([
                    'balance' => Money::round(Money::sub($deposit->balance, $entry->amount)),
                    'months_deducted' => max(0, $deposit->months_deducted - 1),
                ]);
                $entry->delete();
            }

            // Undo the advance repayment.
            foreach (AdvanceRepayment::query()->where('salary_id', $salary->id)->with('advance')->get() as $repayment) {
                $repayment->advance->update([
                    'balance_remaining' => Money::round(Money::add($repayment->advance->balance_remaining, $repayment->amount)),
                    'status' => AdvanceStatus::Open,
                ]);
                $repayment->delete();
            }

            // Undo the holiday payout.
            foreach (HolidayEntry::query()->where('salary_id', $salary->id)->with('allowance')->get() as $entry) {
                $entry->allowance->update(['remaining_days' => Money::round(Money::add($entry->allowance->remaining_days, $entry->days))]);
                $entry->delete();
            }

            Penalty::query()->where('taken_in_salary_id', $salary->id)->update(['taken_in_salary_id' => null]);

            $salary->lines()->delete();
            $salary->delete();
        });
    }

    /**
     * The user's profit in GBP for the month: files they moved to Issued that month (Issued or Clear now).
     * A file that is still in Booking has not earned anything yet.
     */
    public function monthProfit(User $user, int $year, int $month): string
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0, Settings::timezone());
        // dd($start->copy()->utc(), $start->copy()->endOfMonth()->utc());

        return Money::round((string) Booking::query()
            ->where('created_by', $user->id)
            ->whereIn('stage', [BookingStage::Issued->value])
            ->whereBetween('issued_at', [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()])
            ->sum('profit'));

    }

    public function openAdvance(User $user): ?Advance
    {
        return Advance::query()->where('user_id', $user->id)->where('status', AdvanceStatus::Open->value)->first();
    }
}
