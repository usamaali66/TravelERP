<?php

namespace Database\Factories;

use App\Models\Leave;
use App\Models\LeaveDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * One paid day of a leave.
 *
 * @extends Factory<LeaveDay>
 */
class LeaveDayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'leave_id' => Leave::factory(),
            'date' => now()->addWeek()->startOfWeek()->toDateString(),
            'is_paid' => true,
        ];
    }
}
