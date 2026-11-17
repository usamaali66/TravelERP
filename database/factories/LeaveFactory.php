<?php

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A two-day approved leave next week.
 *
 * @extends Factory<Leave>
 */
class LeaveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $from = now()->addWeek()->startOfWeek();

        return [
            'user_id' => User::factory(),
            'from_date' => $from->toDateString(),
            'to_date' => $from->copy()->addDay()->toDateString(),
            'reason' => fake()->sentence(),
            'status' => LeaveStatus::Approved,
        ];
    }
}
