<?php

namespace Database\Factories;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Last month's slip matching the worked example (basic 52,000, net 47,500).
 *
 * @extends Factory<Salary>
 */
class SalaryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $month = now()->subMonthNoOverflow();

        return [
            'user_id' => User::factory(),
            'year' => (int) $month->format('Y'),
            'month' => (int) $month->format('n'),
            'basic_salary' => '52000.00',
            'working_days' => 26,
            'daily_rate' => '2000.00',
            'total_profit_gbp' => '0.00',
            'bonus_threshold_reached' => false,
            'total_in' => '58000.00',
            'total_out' => '10500.00',
            'net_pkr' => '47500.00',
        ];
    }
}
