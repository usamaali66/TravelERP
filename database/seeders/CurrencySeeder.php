<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\InvoiceCounter;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('yourflights.currencies') as $code => [$name, $symbol, $isBase]) {
            Currency::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'symbol' => $symbol, 'is_base' => $isBase, 'is_active' => true]
            );
        }

        // Counters only ever go up; creating them here never resets an existing one.
        foreach ([InvoiceCounter::BOOKING, InvoiceCounter::DRAFT] as $counter) {
            InvoiceCounter::query()->firstOrCreate(['name' => $counter], ['last_number' => 0]);
        }
    }
}
