<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A GBP 100 bank transfer received today.
 *
 * @extends Factory<BookingPayment>
 */
class BookingPaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'amount' => '100.00',
            'currency' => 'GBP',
            'exchange_rate' => '1',
            'amount_gbp' => '100.00',
            'method' => 'bank_transfer',
            'source' => 'bank_transfer',
            'paid_at' => now()->toDateString(),
            'received_by' => User::factory(),
        ];
    }
}
