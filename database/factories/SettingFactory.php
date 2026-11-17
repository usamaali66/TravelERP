<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A custom setting (the real ones are seeded).
 *
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('setting_?????'),
            'value' => '1',
            'type' => 'string',
            'group' => 'General',
            'label' => ucfirst(fake()->words(3, true)),
        ];
    }
}
