<?php

namespace Database\Factories;

use App\Models\Salary;
use App\Models\SalaryLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The basic-salary line of a slip.
 *
 * @extends Factory<SalaryLine>
 */
class SalaryLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'salary_id' => Salary::factory(),
            'kind' => SalaryLine::IN,
            'code' => 'basic',
            'label' => 'Basic salary',
            'amount' => '52000.00',
        ];
    }
}
