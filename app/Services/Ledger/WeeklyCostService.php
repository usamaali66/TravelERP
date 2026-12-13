<?php

namespace App\Services\Ledger;

use App\Enums\BookingStage;
use App\Models\Booking;
use App\Models\Supplier;
use App\Models\SupplierCost;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Currency\RateService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What each consolidator is owed for one week (Monday to Sunday): the tickets issued that week, from the bookings,
 * plus the ticket costs typed by hand. Paying a selection records a normal supplier payment, so the ledger follows.
 *
 * A booking counts as paid once a supplier payment is linked to it, a typed cost once a payment covers it.
 * Deleting that payment makes them unpaid again.
 *
 * @phpstan-type Ticket array{key: string, id: int, date: string, reference: string, description: string, amount: string, currency: string, amount_gbp: string, payment: ?SupplierPayment}
 */
class WeeklyCostService
{
    public function __construct(
        private readonly RateService $rates,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * Suppliers with something in the week (or up to $until, when a date range is chosen), the largest unpaid amount first.
     *
     * @return Collection<int, array{supplier: Supplier, items: Collection<int, Ticket>, total: string, unpaid: string, due: array<string>}>
     */
    public function week(Carbon $monday, ?Carbon $until = null): Collection
    {
        $start = $this->startOf($monday);
        $end = $until === null ? $start->copy()->addDays(6)->endOfDay() : $this->startOf($until)->endOfDay();

        $bookings = $this->issuedBookings()
            ->whereBetween('issued_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->with('supplierPayments')
            ->get();

        $costs = SupplierCost::query()
            ->whereDate('cost_date', '>=', $start->toDateString())
            ->whereDate('cost_date', '<=', $end->toDateString())
            ->with('payment')
            ->get();

        return Supplier::query()
            ->whereKey([...$bookings->pluck('supplier_id')->all(), ...$costs->pluck('supplier_id')->all()])
            ->orderBy('name')
            ->get()
            ->toBase()
            ->map(function (Supplier $supplier) use ($bookings, $costs): array {
                $items = $this->items($bookings->where('supplier_id', $supplier->id), $costs->where('supplier_id', $supplier->id));
                $open = $items->whereNull('payment');

                return [
                    'supplier' => $supplier,
                    'items' => $items,
                    'total' => self::sum($items, 'amount_gbp'),
                    'unpaid' => self::sum($open, 'amount_gbp'),
                    'due' => $open->groupBy('currency')->map(fn (Collection $same): string => self::sum($same, 'amount'))->all(),
                ];
            })
            ->sortByDesc(fn (array $row): float => (float) $row['unpaid'])
            ->values();
    }

    /**
     * Bookings and typed costs as the same kind of line, oldest first.
     *
     * @param  EloquentCollection<int, Booking>  $bookings
     * @param  EloquentCollection<int, SupplierCost>  $costs
     * @return Collection<int, Ticket>
     */
    private function items(EloquentCollection $bookings, EloquentCollection $costs): Collection
    {
        $items = [];

        foreach ($bookings as $booking) {
            $items[] = [
                'key' => 'bookings',
                'id' => $booking->id,
                'date' => $booking->issued_at->copy()->timezone(company_tz())->toDateString(),
                'reference' => (string) $booking->invoice_no,
                'description' => $booking->customer_name.' · PNR '.$booking->pnr,
                'amount' => (string) $booking->supplier_cost_amount,
                'currency' => (string) $booking->supplier_cost_currency,
                'amount_gbp' => (string) $booking->supplier_cost_gbp,
                'payment' => $booking->supplierPayments->first(),
            ];
        }
        foreach ($costs as $cost) {
            $items[] = [
                'key' => 'costs',
                'id' => $cost->id,
                'date' => $cost->cost_date->toDateString(),
                'reference' => (string) $cost->ticket_ref,
                'description' => (string) $cost->description,
                'amount' => (string) $cost->amount,
                'currency' => (string) $cost->currency,
                'amount_gbp' => (string) $cost->amount_gbp,
                'payment' => $cost->payment,
            ];
        }

        return collect($items)->sortBy([['date', 'asc'], ['reference', 'asc']])->values();
    }

    /**
     * Unpaid tickets from before the week: how many, how much, and the Monday of the oldest.
     *
     * @return array{count: int, total: string, oldest: ?Carbon}
     */
    public function unpaidBefore(Carbon $monday): array
    {
        $start = $this->startOf($monday);
        $bookings = $this->issuedBookings()->whereDoesntHave('supplierPayments')->where('issued_at', '<', $start->copy()->utc());
        $costs = SupplierCost::query()->whereNull('supplier_payment_id')->whereDate('cost_date', '<', $start->toDateString());

        $issued = $bookings->clone()->min('issued_at');
        $typed = $costs->clone()->min('cost_date');
        $dates = array_filter([
            $issued === null ? null : Carbon::parse($issued, 'UTC')->timezone(company_tz())->toDateString(),
            $typed === null ? null : Carbon::parse($typed)->toDateString(),
        ]);

        return [
            'count' => $bookings->count() + $costs->count(),
            'total' => Money::round(Money::add((string) $bookings->sum('supplier_cost_gbp'), (string) $costs->sum('amount_gbp'))),
            'oldest' => $dates === [] ? null : Carbon::parse(min($dates))->startOfWeek(Carbon::MONDAY),
        ];
    }

    /**
     * Mark the chosen tickets as paid: one supplier payment per currency, for exactly their total.
     *
     * The statement page passes $issuedOnly = false: it lists every booking with a cost as owed, issued or not.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, SupplierPayment>
     */
    public function pay(Supplier $supplier, array $data, User $actor, bool $issuedOnly = true): Collection
    {
        $bookingIds = array_values(array_unique(array_map('intval', $data['bookings'] ?? [])));
        $costIds = array_values(array_unique(array_map('intval', $data['costs'] ?? [])));

        if ($bookingIds === [] && $costIds === []) {
            throw ValidationException::withMessages(['items' => 'Choose at least one ticket to pay.']);
        }

        return DB::transaction(function () use ($supplier, $data, $actor, $bookingIds, $costIds, $issuedOnly): Collection {
            // The supplier is locked, so two people pressing the button together cannot pay the same ticket twice.
            Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();

            $tickets = $issuedOnly ? $this->issuedBookings() : Booking::query()->where('supplier_cost_amount', '>', 0);
            $bookings = $tickets->where('supplier_id', $supplier->id)->whereKey($bookingIds)->whereDoesntHave('supplierPayments')->get();
            $costs = SupplierCost::query()->where('supplier_id', $supplier->id)->whereKey($costIds)->whereNull('supplier_payment_id')->get();

            if ($bookings->count() !== count($bookingIds) || $costs->count() !== count($costIds)) {
                throw ValidationException::withMessages(['items' => 'Some of these tickets were already paid or changed. Check the list and try again.']);
            }

            return $bookings->toBase()->pluck('supplier_cost_currency')->concat($costs->toBase()->pluck('currency'))->unique()->values()
                ->map(function (string $currency) use ($supplier, $data, $actor, $bookings, $costs): SupplierPayment {
                    $paidBookings = $bookings->where('supplier_cost_currency', $currency);
                    $paidCosts = $costs->where('currency', $currency);

                    $payment = $this->ledger->recordPayment($supplier, [
                        'paid_on' => $data['paid_on'],
                        'amount' => Money::add('0', ...$paidBookings->pluck('supplier_cost_amount')->values()->all(), ...$paidCosts->pluck('amount')->values()->all()),
                        'currency' => $currency,
                        'method' => $data['method'] ?? null,
                        'reference' => $data['reference'] ?? null,
                        'note' => 'Weekly tickets: '.($paidBookings->count() + $paidCosts->count()),
                    ], $paidBookings->modelKeys(), $actor);

                    $paidCosts->each(fn (SupplierCost $cost) => $cost->update(['supplier_payment_id' => $payment->id]));

                    return $payment;
                });
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCost(array $data, User $actor, ?SupplierCost $cost = null): SupplierCost
    {
        $rate = $this->rates->rate($data['currency'], $data['cost_date'], 'currency');
        $values = [
            'supplier_id' => (int) $data['supplier_id'],
            'cost_date' => $data['cost_date'],
            'ticket_ref' => $data['ticket_ref'],
            'description' => $data['description'] ?? null,
            'amount' => Money::round($data['amount']),
            'currency' => $data['currency'],
            'exchange_rate' => $rate,
            'amount_gbp' => Money::round(Money::mul($data['amount'], $rate)),
        ];

        if ($cost === null) {
            return SupplierCost::query()->create([...$values, 'created_by' => $actor->id]);
        }

        $cost->update($values);

        return $cost;
    }

    /**
     * Tickets bought from a supplier: files that were issued and have a cost.
     *
     * @return Builder<Booking>
     */
    private function issuedBookings(): Builder
    {
        return Booking::query()
            ->whereIn('stage', [BookingStage::Issued->value, BookingStage::Clear->value])
            ->whereNotNull('issued_at')
            ->whereNotNull('supplier_id')
            ->where('supplier_cost_amount', '>', 0);
    }

    private function startOf(Carbon $monday): Carbon
    {
        return Carbon::parse($monday->toDateString(), company_tz())->startOfDay();
    }

    /**
     * @param  Collection<int, Ticket>  $items
     */
    private static function sum(Collection $items, string $key): string
    {
        return Money::round(Money::add('0', ...$items->pluck($key)->values()->all()));
    }
}
