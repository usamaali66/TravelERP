<?php

namespace Database\Factories;

use App\Enums\PenaltyTarget;
use App\Models\RestrictionRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An agent rule with a default fine of PKR 500.
 *
 * @extends Factory<RestrictionRule>
 */
class RestrictionRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => fake()->sentence(),
            'default_amount' => '500.00',
            'currency' => 'PKR',
            'applies_to' => PenaltyTarget::Agent,
            'is_active' => true,
        ];
    }
}
