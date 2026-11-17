<?php

namespace Database\Factories;

use App\Models\DraftType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An informational draft type with one required text field.
 *
 * @extends Factory<DraftType>
 */
class DraftTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true).' draft';

        return [
            'name' => ucfirst($name),
            'slug' => str($name)->slug()->toString(),
            'fields_schema' => [['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => true]],
            'is_active' => true,
        ];
    }
}
