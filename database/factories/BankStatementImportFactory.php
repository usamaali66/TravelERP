<?php

namespace Database\Factories;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A CSV statement import with ten rows.
 *
 * @extends Factory<BankStatementImport>
 */
class BankStatementImportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bank_account_id' => BankAccount::factory(),
            'original_name' => 'statement-'.fake()->date('Ymd').'.csv',
            'rows_total' => 10,
            'rows_imported' => 10,
            'rows_skipped' => 0,
        ];
    }
}
