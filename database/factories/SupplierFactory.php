<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A GBP-billing supplier.
 *
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Travel',
            'billing_currency' => 'GBP',
            'email' => fake()->companyEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'is_active' => true,
        ];
    }
}
