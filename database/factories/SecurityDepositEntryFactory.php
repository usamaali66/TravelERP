<?php

namespace Database\Factories;

use App\Models\SecurityDeposit;
use App\Models\SecurityDepositEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A monthly deduction of PKR 2,000.
 *
 * @extends Factory<SecurityDepositEntry>
 */
class SecurityDepositEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'security_deposit_id' => SecurityDeposit::factory(),
            'kind' => SecurityDepositEntry::KIND_DEDUCTION,
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('n'),
            'amount' => '2000.00',
            'is_cleared' => false,
            'cleared_amount' => '0.00',
        ];
    }
}
