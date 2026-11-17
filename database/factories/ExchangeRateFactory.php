<?php

namespace Database\Factories;

use App\Models\ExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A USD rate in force since last month.
 *
 * @extends Factory<ExchangeRate>
 */
class ExchangeRateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'currency_code' => 'USD',
            'rate_to_gbp' => '0.79000000',
            'effective_date' => now()->subMonth()->toDateString(),
            'note' => 'Typed from the bank rate',
        ];
    }
}
