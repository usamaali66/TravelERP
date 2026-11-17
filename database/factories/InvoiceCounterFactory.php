<?php

namespace Database\Factories;

use App\Models\InvoiceCounter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A named counter (the real ones are seeded).
 *
 * @extends Factory<InvoiceCounter>
 */
class InvoiceCounterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->lexify('counter_?????'),
            'last_number' => 0,
        ];
    }
}
