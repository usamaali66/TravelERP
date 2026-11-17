<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\BookingPassenger;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An adult passenger with fare 400 and no fees.
 *
 * @extends Factory<BookingPassenger>
 */
class BookingPassengerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'title' => 'mr',
            'first_name' => fake()->firstName(),
            'surname' => fake()->lastName(),
            'date_of_birth' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'fare' => '400.00',
            'admin_fees' => '0.00',
            'additional_taxes' => '0.00',
            'card_charges_deduction' => '0.00',
            'payment_received_from_card' => '0.00',
        ];
    }
}
