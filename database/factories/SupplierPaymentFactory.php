<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A GBP 200 payment to a supplier.
 *
 * @extends Factory<SupplierPayment>
 */
class SupplierPaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'paid_on' => now()->toDateString(),
            'amount' => '200.00',
            'currency' => 'GBP',
            'exchange_rate' => '1',
            'amount_gbp' => '200.00',
            'method' => 'bank_transfer',
            'reference' => fake()->bothify('PAY####'),
        ];
    }
}
