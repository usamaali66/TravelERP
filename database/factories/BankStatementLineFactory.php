<?php

namespace Database\Factories;

use App\Enums\BankLineStatus;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An unmatched credit line of GBP 300.
 *
 * @extends Factory<BankStatementLine>
 */
class BankStatementLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bank_account_id' => BankAccount::factory(),
            'line_date' => now()->subDay()->toDateString(),
            'description' => 'CARD SETTLEMENT '.strtoupper(fake()->bothify('??####')),
            'reference' => fake()->bothify('REF####'),
            'amount' => '300.00',
            'status' => BankLineStatus::Unmatched,
        ];
    }
}
