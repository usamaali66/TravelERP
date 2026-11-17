<?php

namespace Database\Factories;

use App\Models\HolidayAllowance;
use App\Models\HolidayEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * One holiday payout on a month.
 *
 * @extends Factory<HolidayEntry>
 */
class HolidayEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'holiday_allowance_id' => HolidayAllowance::factory(),
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('n'),
            'days' => '1.00',
            'amount' => '2000.00',
        ];
    }
}
