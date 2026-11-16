<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use Illuminate\Database\Seeder;

class OrganisationSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('yourflights.departments') as $name) {
            Department::withoutEvents(fn () => Department::query()->firstOrCreate(['name' => $name]));
        }

        foreach (config('yourflights.designations') as $name) {
            Designation::withoutEvents(fn () => Designation::query()->firstOrCreate(['name' => $name]));
        }
    }
}
