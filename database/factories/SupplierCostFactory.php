<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An unpaid ticket cost of GBP 300 from today.
 *
 * @extends Factory<SupplierCost>
 */
class SupplierCostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'cost_date' => company_today()->toDateString(),
            'ticket_ref' => fake()->numerify('157-##########'),
            'description' => fake()->sentence(3),
            'amount' => '300.00',
            'currency' => 'GBP',
            'exchange_rate' => '1',
            'amount_gbp' => '300.00',
        ];
    }
}
