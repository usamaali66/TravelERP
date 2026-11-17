<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: an active agent.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password-for-tests'),
            'remember_token' => Str::random(10),
            'role_id' => fn () => Role::query()->where('slug', 'agent')->value('id'),
            'is_active' => true,
            'must_change_password' => false,
            'joining_date' => now()->subYear()->toDateString(),
            'basic_salary' => 52000,
            'security_amount' => 2000,
            'holiday_days' => 10,
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function role(string $slug): static
    {
        return $this->state(fn (): array => ['role_id' => Role::query()->where('slug', $slug)->value('id')]);
    }

    public function reportsTo(User $manager): static
    {
        return $this->state(fn (): array => ['reports_to_id' => $manager->id]);
    }
}
