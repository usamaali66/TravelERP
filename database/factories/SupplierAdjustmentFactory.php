<?php

namespace Database\Factories;

use App\Enums\AdjustmentDirection;
use App\Models\Supplier;
use App\Models\SupplierAdjustment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A GBP 50 refund that lowers the amount owed.
 *
 * @extends Factory<SupplierAdjustment>
 */
class SupplierAdjustmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'adjusted_on' => now()->toDateString(),
            'kind' => 'refund',
            'direction' => AdjustmentDirection::Decrease,
            'amount' => '50.00',
            'currency' => 'GBP',
            'exchange_rate' => '1',
            'amount_gbp' => '50.00',
            'note' => fake()->sentence(),
        ];
    }
}
