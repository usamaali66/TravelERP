<?php

namespace Database\Factories;

use App\Models\AgentTarget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A monthly target of 20 bookings and GBP 2,000 profit, in force from the start of this month.
 *
 * @extends Factory<AgentTarget>
 */
class AgentTargetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'effective_from' => now()->startOfMonth()->toDateString(),
            'target_bookings' => 20,
            'target_profit_gbp' => '2000.00',
        ];
    }
}
