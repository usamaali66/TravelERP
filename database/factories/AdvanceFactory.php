<?php

namespace Database\Factories;

use App\Enums\AdvanceStatus;
use App\Models\Advance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open advance of PKR 30,000 repaid at 5,000 a month.
 *
 * @extends Factory<Advance>
 */
class AdvanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount' => '30000.00',
            'monthly_repayment' => '5000.00',
            'balance_remaining' => '30000.00',
            'given_on' => now()->subMonth()->toDateString(),
            'status' => AdvanceStatus::Open,
            'note' => fake()->sentence(),
        ];
    }
}
