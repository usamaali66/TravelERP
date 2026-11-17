<?php

namespace Database\Factories;

use App\Models\Airline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An airline with a unique two-letter code.
 *
 * @extends Factory<Airline>
 */
class AirlineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('?#')),
            'name' => fake()->company().' Airways',
        ];
    }
}
