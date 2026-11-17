<?php

namespace Database\Factories;

use App\Models\BankAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A GBP business account (only the last four digits are stored).
 *
 * @extends Factory<BankAccount>
 */
class BankAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Business current account',
            'bank' => fake()->randomElement(['Barclays', 'HSBC', 'Lloyds', 'NatWest']),
            'currency' => 'GBP',
            'last4' => fake()->numerify('####'),
            'is_active' => true,
        ];
    }
}
