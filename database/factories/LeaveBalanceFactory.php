<?php

namespace Database\Factories;

use App\Models\LeaveBalance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * This year's balance: 6 planned and 4 emergency days, none used.
 *
 * @extends Factory<LeaveBalance>
 */
class LeaveBalanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'year' => (int) now()->format('Y'),
            'planned_total' => 6,
            'planned_used' => 0,
            'emergency_total' => 4,
            'emergency_used' => 0,
        ];
    }
}
