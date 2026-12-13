<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Base data every install needs. Idempotent: safe to run twice.
 * There is no demo data: real data comes from the old portal (php artisan legacy:import).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SettingSeeder::class,
            LookupSeeder::class,
            FeatureSeeder::class,
            RoleSeeder::class,
            CurrencySeeder::class,
            OrganisationSeeder::class,
            DraftTypeSeeder::class,
            CreatorSeeder::class,
        ]);
    }
}
