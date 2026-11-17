<?php

namespace Database\Factories;

use App\Models\Advance;
use App\Models\AdvanceRepayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * One monthly repayment of an advance.
 *
 * @extends Factory<AdvanceRepayment>
 */
class AdvanceRepaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'advance_id' => Advance::factory(),
            'amount' => '5000.00',
            'paid_on' => now()->toDateString(),
        ];
    }
}
