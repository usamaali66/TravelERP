<?php

namespace Database\Factories;

use App\Enums\BookingStage;
use App\Models\Booking;
use App\Models\BookingStageLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A move from booking to issued.
 *
 * @extends Factory<BookingStageLog>
 */
class BookingStageLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'from_stage' => BookingStage::Booking,
            'to_stage' => BookingStage::Issued,
            'user_id' => User::factory(),
        ];
    }
}
