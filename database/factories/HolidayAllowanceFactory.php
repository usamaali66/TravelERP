<?php

namespace Database\Factories;

use App\Models\HolidayAllowance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * This year's paid-holiday allowance of 10 days.
 *
 * @extends Factory<HolidayAllowance>
 */
class HolidayAllowanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'year' => (int) now()->format('Y'),
            'total_days' => 10,
            'remaining_days' => 10,
        ];
    }
}
