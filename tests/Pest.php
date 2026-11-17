<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case
|--------------------------------------------------------------------------
| Every test boots the application on an in-memory SQLite database that is
| migrated and seeded once, then wrapped in a transaction per test.
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Sign in as a new user with the given seeded role and return the user.
 *
 * @param  array<string, mixed>  $attributes
 */
function actingAsRole(string $slug, array $attributes = []): User
{
    return test()->actingAsRole($slug, $attributes);
}

/**
 * A new user with the given seeded role (not signed in).
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(string $slug, array $attributes = []): User
{
    return test()->userWithRole($slug, $attributes);
}

function roleId(string $slug): int
{
    return (int) Role::query()->where('slug', $slug)->value('id');
}

/**
 * The seeded Creator (owner) account.
 */
function creator(): User
{
    return User::query()->whereHas('role', fn ($role) => $role->where('slug', Role::CREATOR))->orderBy('id')->firstOrFail();
}
