<?php

namespace Database\Factories;

use App\Models\Feature;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A permission feature (module) with all five switches.
 *
 * @extends Factory<Feature>
 */
class FeatureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('feature_?????'),
            'label' => ucfirst(fake()->words(2, true)),
            'group' => 'Flight sales',
            'switches' => ['view', 'create', 'edit', 'update', 'delete'],
        ];
    }
}
