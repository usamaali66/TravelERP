<?php

namespace Database\Factories;

use App\Enums\PenaltyStatus;
use App\Enums\PenaltyTarget;
use App\Models\Penalty;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An active agent fine of PKR 500 dated today.
 *
 * @extends Factory<Penalty>
 */
class PenaltyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'applies_to' => PenaltyTarget::Agent,
            'user_id' => User::factory(),
            'amount' => '500.00',
            'currency' => 'PKR',
            'penalty_date' => now()->toDateString(),
            'reason' => 'Late for the shift',
            'status' => PenaltyStatus::Active,
        ];
    }
}
