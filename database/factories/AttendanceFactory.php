<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An on-time day: in at 09:00, out at 18:00.
 *
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $date = now()->subDay()->toDateString();

        return [
            'user_id' => User::factory(),
            'date' => $date,
            'check_in' => $date.' 09:00:00',
            'check_out' => $date.' 18:00:00',
            'is_late' => false,
            'left_early' => false,
        ];
    }
}
