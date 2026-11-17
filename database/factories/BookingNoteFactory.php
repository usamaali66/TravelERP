<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A note on a booking.
 *
 * @extends Factory<BookingNote>
 */
class BookingNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
