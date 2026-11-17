<?php

namespace Database\Factories;

use App\Enums\FollowUpType;
use App\Models\FollowUp;
use App\Models\Inquiry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A pending inquiry call scheduled for tomorrow (yellow).
 *
 * @extends Factory<FollowUp>
 */
class FollowUpFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inquiry_id' => Inquiry::factory(),
            'type' => FollowUpType::InquiryCall,
            'assigned_to' => User::factory(),
            'scheduled_at' => now()->addDay(),
            'notes' => fake()->sentence(),
        ];
    }
}
