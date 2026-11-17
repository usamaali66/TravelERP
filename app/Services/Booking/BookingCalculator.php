<?php

namespace App\Services\Booking;

use App\Support\Money;

/**
 * The money box of a booking. The one and only place these formulas live:
 *
 *   passenger total = fare + admin fees + additional taxes
 *   sale price      = Σ passenger totals                     (GBP)
 *   supplier cost   = supplier cost amount × exchange rate    (GBP)
 *   card charges    = Σ passengers' card charges deduction
 *   profit          = sale price − supplier cost − card charges
 *   remaining       = sale price − received
 *
 * Intermediate values keep full precision; each figure is rounded half up to 2 dp once, at the end.
 */
class BookingCalculator
{
    /**
     * @param  list<array<string, mixed>>  $passengers  each with fare, admin_fees, additional_taxes, card_charges_deduction
     * @return array{passenger_totals: list<string>, sale_price: string, supplier_cost_gbp: string, card_charges_total: string, profit: string, received_total: string, remaining: string}
     */
    public function calculate(array $passengers, mixed $supplierCostAmount, mixed $exchangeRate = '1', mixed $received = '0'): array
    {
        $sale = '0';
        $cardCharges = '0';
        $totals = [];

        foreach ($passengers as $passenger) {
            $total = Money::add($passenger['fare'] ?? 0, $passenger['admin_fees'] ?? 0, $passenger['additional_taxes'] ?? 0);
            $totals[] = Money::round($total);
            $sale = Money::add($sale, $total);
            $cardCharges = Money::add($cardCharges, $passenger['card_charges_deduction'] ?? 0);
        }

        $supplierCostGbp = Money::mul($supplierCostAmount, $exchangeRate);
        $profit = Money::sub($sale, $supplierCostGbp, $cardCharges);
        $remaining = Money::sub($sale, $received);

        return [
            'passenger_totals' => $totals,
            'sale_price' => Money::round($sale),
            'supplier_cost_gbp' => Money::round($supplierCostGbp),
            'card_charges_total' => Money::round($cardCharges),
            'profit' => Money::round($profit),
            'received_total' => Money::round($received),
            'remaining' => Money::round($remaining),
        ];
    }
}
