<?php

namespace Database\Factories;

use App\Models\SecurityDeposit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An empty security-deposit account.
 *
 * @extends Factory<SecurityDeposit>
 */
class SecurityDepositFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'balance' => '0.00',
            'months_deducted' => 0,
            'paid_total' => '0.00',
        ];
    }
}
