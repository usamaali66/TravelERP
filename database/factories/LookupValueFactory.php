<?php

namespace Database\Factories;

use App\Models\LookupValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A value in a lookup list.
 *
 * @extends Factory<LookupValue>
 */
class LookupValueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'group' => 'payment_sources',
            'key' => fake()->unique()->lexify('source_?????'),
            'label' => ucfirst(fake()->word()),
            'sort' => 99,
            'is_active' => true,
        ];
    }
}
