<?php

namespace Database\Seeders;

use App\Models\LookupValue;
use App\Support\Lookup;
use Illuminate\Database\Seeder;

class LookupSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('yourflights.lookups') as $group => [, $values]) {
            $sort = 0;
            foreach ($values as $key => $label) {
                $sort += 10;
                LookupValue::withoutEvents(fn () => LookupValue::query()->firstOrCreate(
                    ['group' => $group, 'key' => $key],
                    ['label' => $label, 'sort' => $sort, 'is_active' => true]
                ));
            }
        }

        Lookup::flush();
    }
}
