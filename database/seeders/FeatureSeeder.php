<?php

namespace Database\Seeders;

use App\Models\Feature;
use Illuminate\Database\Seeder;

class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $sort = 0;
        foreach (config('yourflights.features') as $key => [$label, $group, $switches]) {
            $sort += 10;
            Feature::query()->updateOrCreate(
                ['key' => $key],
                ['label' => $label, 'group' => $group, 'switches' => $switches, 'sort' => $sort]
            );
        }
    }
}
