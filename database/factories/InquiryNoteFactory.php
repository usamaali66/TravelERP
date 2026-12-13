<?php

namespace Database\Factories;

use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A note on an inquiry.
 *
 * @extends Factory<InquiryNote>
 */
class InquiryNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inquiry_id' => Inquiry::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
