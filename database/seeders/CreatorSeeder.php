<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Services\Access\UserService;
use Illuminate\Database\Seeder;
use RuntimeException;

class CreatorSeeder extends Seeder
{
    /**
     * Creates the owner account from ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD.
     * The password is never hard-coded; the seeder stops with a clear message when one is missing.
     */
    public function run(): void
    {
        $name = (string) config('yourflights.admin.name');
        $email = (string) config('yourflights.admin.email');
        $password = (string) config('yourflights.admin.password');

        if ($name === '' || $email === '' || $password === '') {
            throw new RuntimeException(
                'Set ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env before seeding (the Creator account is created from them).'
            );
        }

        if (strlen($password) < 10) {
            throw new RuntimeException('ADMIN_PASSWORD must be at least 10 characters.');
        }

        $role = Role::query()->where('slug', Role::CREATOR)->firstOrFail();
        $service = app(UserService::class);

        $existing = User::query()->withTrashed()->where('email', $email)->first();
        if ($existing !== null) {
            $service->ensureAccounts($existing);

            return;
        }

        User::withoutEvents(fn () => $service->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role_id' => $role->id,
            'is_active' => true,
            'joining_date' => company_today()->toDateString(),
            'basic_salary' => 0,
            'security_amount' => 0,
            'holiday_days' => 0,
        ]));
    }
}
