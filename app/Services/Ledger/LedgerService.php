<?php

namespace App\Services\Ledger;

use App\Enums\AdjustmentDirection;
use App\Enums\BankLineStatus;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Booking;
use App\Models\Supplier;
use App\Models\SupplierAdjustment;
use App\Models\SupplierCost;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Currency\RateService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier ledger: how much is owed to each supplier and how much is left. Everything is derived
 * from bookings, typed ticket costs, supplier payments and adjustments, so it can never go stale.
 *
 *   balance = owed (supplier cost of live bookings + typed ticket costs) − paid ± adjustments
 */
class LedgerService
{
    public function __construct(private readonly RateService $rates) {}

    /**
     * One row per supplier, largest balance first.
     *
     * @return Collection<int, array{supplier: Supplier, owed: string, paid: string, adjustments: string, balance: string, by_currency: array<string, string>}>
     */
    public function summary(?string $from = null, ?string $to = null): Collection
    {
        $totals = fn (Builder $query, string $column): Collection => $query->selectRaw('supplier_id, sum('.$column.') as total')->groupBy('supplier_id')->pluck('total', 'supplier_id');

        $owed = $totals($this->bookingsBetween($from, $to), 'supplier_cost_gbp');
        $typed = $totals($this->datedBetween(SupplierCost::query(), 'cost_date', $from, $to), 'amount_gbp');
        $paid = $totals($this->datedBetween(SupplierPayment::query(), 'paid_on', $from, $to), 'amount_gbp');
        $up = $totals($this->datedBetween(SupplierAdjustment::query()->where('direction', AdjustmentDirection::Increase->value), 'adjusted_on', $from, $to), 'amount_gbp');
        $down = $totals($this->datedBetween(SupplierAdjustment::query()->where('direction', AdjustmentDirection::Decrease->value), 'adjusted_on', $from, $to), 'amount_gbp');

        return Supplier::query()->orderBy('name')->get()->map(function (Supplier $supplier) use ($owed, $typed, $paid, $up, $down, $from, $to): array {
            $o = Money::add($owed[$supplier->id] ?? 0, $typed[$supplier->id] ?? 0);
            $p = (string) ($paid[$supplier->id] ?? 0);
            $adjust = Money::sub($up[$supplier->id] ?? 0, $down[$supplier->id] ?? 0);

            return [
                'supplier' => $supplier,
                'owed' => Money::round($o),
                'paid' => Money::round($p),
                'adjustments' => Money::round($adjust),
                'balance' => Money::round(Money::add(Money::sub($o, $p), $adjust)),
                'by_currency' => $this->byCurrency($supplier, $from, $to),
            ];
        })->sortByDesc(fn (array $row) => (float) $row['balance'])->values();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function datedBetween(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->whereDate($column, '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate($column, '<=', $to));
    }

    /**
     * Bookings are dated by the day they were added, in the company's time zone, as on the statement.
     *
     * @return Builder<Booking>
     */
    private function bookingsBetween(?string $from, ?string $to): Builder
    {
        return Booking::query()
            ->when($from, fn (Builder $q) => $q->where('created_at', '>=', Carbon::parse($from, company_tz())->startOfDay()->utc()))
            ->when($to, fn (Builder $q) => $q->where('created_at', '<=', Carbon::parse($to, company_tz())->endOfDay()->utc()));
    }

    /**
     * The balance in each original currency (bookings, ticket costs, payments and adjustments in that currency).
     *
     * @return array<string, string>
     */
    public function byCurrency(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $result = [];

        foreach ($this->bookingsBetween($from, $to)->where('supplier_id', $supplier->id)->selectRaw('supplier_cost_currency as c, sum(supplier_cost_amount) as t')->groupBy('supplier_cost_currency')->toBase()->get() as $row) {
            $result[$row->c] = Money::add($result[$row->c] ?? 0, $row->t);
        }
        foreach ($this->datedBetween(SupplierCost::query(), 'cost_date', $from, $to)->where('supplier_id', $supplier->id)->selectRaw('currency as c, sum(amount) as t')->groupBy('currency')->toBase()->get() as $row) {
            $result[$row->c] = Money::add($result[$row->c] ?? 0, $row->t);
        }
        foreach ($this->datedBetween(SupplierPayment::query(), 'paid_on', $from, $to)->where('supplier_id', $supplier->id)->selectRaw('currency as c, sum(amount) as t')->groupBy('currency')->toBase()->get() as $row) {
            $result[$row->c] = Money::sub($result[$row->c] ?? 0, $row->t);
        }
        foreach ($this->datedBetween(SupplierAdjustment::query(), 'adjusted_on', $from, $to)->where('supplier_id', $supplier->id)->get() as $adjustment) {
            $result[$adjustment->currency] = $adjustment->direction === AdjustmentDirection::Increase
                ? Money::add($result[$adjustment->currency] ?? 0, $adjustment->amount)
                : Money::sub($result[$adjustment->currency] ?? 0, $adjustment->amount);
        }

        return array_map(fn ($value) => Money::round($value), $result);
    }

    /**
     * Statement for a date range: opening balance, dated lines and running balance (GBP).
     *
     * @return array{opening: string, lines: list<array<string, mixed>>, closing: string}
     */
    public function statement(Supplier $supplier, string $from, string $to): array
    {
        $start = Carbon::parse($from, company_tz())->startOfDay();
        $end = Carbon::parse($to, company_tz())->endOfDay();

        $entries = collect();

        foreach (Booking::query()->where('supplier_id', $supplier->id)->with('supplierPayments')->get() as $booking) {
            $entries->push([
                'date' => $booking->created_at->copy()->timezone(company_tz())->toDateString(),
                'type' => 'Booking',
                'reference' => $booking->invoice_no,
                'description' => $booking->customer_name.' · '.$booking->route(),
                'original' => Money::format($booking->supplier_cost_amount, $booking->supplier_cost_currency),
                'debit' => (string) $booking->supplier_cost_gbp,
                'credit' => '0',
                'booking_id' => $booking->id,
                'sort' => 1,
                'pay_key' => 'bookings',
                'pay_id' => $booking->id,
                'payment' => $booking->supplierPayments->first(),
            ]);
        }
        foreach (SupplierCost::query()->where('supplier_id', $supplier->id)->with('payment')->get() as $cost) {
            $entries->push([
                'date' => $cost->cost_date->toDateString(),
                'type' => 'Ticket cost',
                'reference' => $cost->ticket_ref,
                'description' => (string) $cost->description,
                'original' => Money::format($cost->amount, $cost->currency),
                'debit' => (string) $cost->amount_gbp,
                'credit' => '0',
                'booking_id' => null,
                'sort' => 1,
                'pay_key' => 'costs',
                'pay_id' => $cost->id,
                'payment' => $cost->payment,
            ]);
        }
        foreach (SupplierPayment::query()->where('supplier_id', $supplier->id)->get() as $payment) {
            $entries->push([
                'date' => $payment->paid_on->toDateString(),
                'type' => 'Payment',
                'reference' => $payment->reference ?: 'Payment #'.$payment->id,
                'description' => trim(($payment->method ? lookup_label('payment_methods', $payment->method).' · ' : '').(string) $payment->note),
                'original' => Money::format($payment->amount, $payment->currency),
                'debit' => '0',
                'credit' => (string) $payment->amount_gbp,
                'booking_id' => null,
                'sort' => 2,
            ]);
        }
        foreach (SupplierAdjustment::query()->where('supplier_id', $supplier->id)->with('booking')->get() as $adjustment) {
            $increase = $adjustment->direction === AdjustmentDirection::Increase;
            $entries->push([
                'date' => $adjustment->adjusted_on->toDateString(),
                'type' => $adjustment->kindLabel(),
                'reference' => $adjustment->booking->invoice_no ?? 'Adjustment #'.$adjustment->id,
                'description' => (string) $adjustment->note,
                'original' => Money::format($adjustment->amount, $adjustment->currency),
                'debit' => $increase ? (string) $adjustment->amount_gbp : '0',
                'credit' => $increase ? '0' : (string) $adjustment->amount_gbp,
                'booking_id' => $adjustment->booking_id,
                'sort' => 3,
            ]);
        }

        $entries = $entries->sortBy([['date', 'asc'], ['sort', 'asc']])->values();
        $opening = '0';
        $lines = [];
        $running = '0';

        foreach ($entries as $entry) {
            $delta = Money::sub($entry['debit'], $entry['credit']);

            if ($entry['date'] < $start->toDateString()) {
                $opening = Money::add($opening, $delta);
                $running = $opening;

                continue;
            }
            if ($entry['date'] > $end->toDateString()) {
                continue;
            }

            $running = Money::add($running, $delta);
            $lines[] = [...$entry, 'debit' => Money::round($entry['debit']), 'credit' => Money::round($entry['credit']), 'balance' => Money::round($running)];
        }

        return ['opening' => Money::round($opening), 'lines' => $lines, 'closing' => Money::round($running)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $bookingIds
     */
    public function recordPayment(Supplier $supplier, array $data, array $bookingIds, User $actor, ?SupplierPayment $payment = null): SupplierPayment
    {
        $rate = $this->rates->rate($data['currency'], $data['paid_on'], 'currency');
        $line = $payment?->bankLine;

        if ($line !== null && $data['currency'] !== $line->account?->currency) {
            throw ValidationException::withMessages(['currency' => 'This was paid from a '.$line->account?->currency.' bank account, so the currency stays '.$line->account?->currency.'.']);
        }

        return DB::transaction(function () use ($supplier, $data, $bookingIds, $actor, $payment, $rate, $line): SupplierPayment {
            $values = [
                'supplier_id' => $supplier->id,
                'paid_on' => $data['paid_on'],
                'amount' => Money::round($data['amount']),
                'currency' => $data['currency'],
                'exchange_rate' => $rate,
                'amount_gbp' => Money::round(Money::mul($data['amount'], $rate)),
                'method' => $data['method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ];

            $payment === null
                ? $payment = SupplierPayment::query()->create([...$values, 'created_by' => $actor->id])
                : $payment->update($values);

            // An edited bank payment moves the bank balance with it.
            $line?->update(['line_date' => $values['paid_on'], 'amount' => Money::round(Money::sub('0', $values['amount'])), 'reference' => $values['reference']]);

            $payment->bookings()->sync(Booking::query()->where('supplier_id', $supplier->id)->whereIn('id', $bookingIds)->pluck('id'));

            return $payment;
        });
    }

    /**
     * Pay a supplier from a company bank account: a ledger payment in the account's currency, plus the statement
     * line that takes the money off the balance (handled like a typed withdrawal, so a later CSV import does not
     * count it twice).
     *
     * @param  array<string, mixed>  $data  amount, paid_on, reference
     */
    public function payFromBank(BankAccount $account, Supplier $supplier, array $data, User $actor): SupplierPayment
    {
        return DB::transaction(function () use ($account, $supplier, $data, $actor): SupplierPayment {
            $line = BankStatementLine::query()->create([
                'bank_account_id' => $account->id,
                'line_date' => $data['paid_on'],
                'description' => mb_substr('Supplier payment: '.$supplier->name, 0, 500),
                'reference' => $data['reference'] ?? null,
                'amount' => Money::round(Money::sub('0', (string) $data['amount'])),
                'is_withdrawal' => true,
                'status' => BankLineStatus::Unmatched,
            ]);

            $payment = $this->recordPayment($supplier, [...$data, 'currency' => $account->currency, 'method' => 'bank_transfer'], [], $actor);
            $payment->forceFill(['bank_line_id' => $line->id])->save();

            return $payment;
        });
    }

    /**
     * Take back a supplier payment; money paid from a bank account returns to its balance.
     */
    public function deletePayment(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $line = $payment->bankLine;
            $payment->delete();
            $line?->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveAdjustment(Supplier $supplier, array $data, User $actor, ?SupplierAdjustment $adjustment = null): SupplierAdjustment
    {
        $rate = $this->rates->rate($data['currency'], $data['adjusted_on'], 'currency');
        $values = [
            'supplier_id' => $supplier->id,
            'booking_id' => $data['booking_id'] ?? null,
            'adjusted_on' => $data['adjusted_on'],
            'kind' => $data['kind'],
            'direction' => $data['direction'],
            'amount' => Money::round($data['amount']),
            'currency' => $data['currency'],
            'exchange_rate' => $rate,
            'amount_gbp' => Money::round(Money::mul($data['amount'], $rate)),
            'note' => $data['note'] ?? null,
        ];

        if ($adjustment === null) {
            return SupplierAdjustment::query()->create([...$values, 'created_by' => $actor->id]);
        }

        $adjustment->update($values);

        return $adjustment;
    }
}
