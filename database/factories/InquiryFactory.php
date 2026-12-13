<?php

namespace Database\Factories;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A new, unassigned website inquiry.
 *
 * @extends Factory<Inquiry>
 */
class InquiryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'message' => 'Looking for a return flight to '.fake()->city().'.',
            'source_url' => 'https://example.com/contact',
            'departure' => 'London',
            'destination' => fake()->city(),
            'departure_date' => now()->addDays(30)->toDateString(),
            'return_date' => now()->addDays(45)->toDateString(),
            'status' => InquiryStatus::Intake,
        ];
    }
}
