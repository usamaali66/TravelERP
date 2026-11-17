<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use App\Services\Access\ScopeResolver;
use App\Support\Lookup;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every test starts from the base seed (roles and default grid, settings, lookups, currencies, Creator).
     */
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Static caches must not leak from one test into the next.
        Settings::flush();
        Lookup::flush();
        app(ScopeResolver::class)->forgetTeams();

        // Uploads never touch the real disks during tests.
        Storage::fake('local');
        Storage::fake('public');
    }

    /**
     * A new active user with the given seeded role (creator, team-manager, team-leader, agent, read-only).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithRole(string $slug, array $attributes = []): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('slug', $slug)->value('id'),
            ...$attributes,
        ]);
    }

    /**
     * Sign in as a new user with the given seeded role.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function actingAsRole(string $slug, array $attributes = []): User
    {
        $user = $this->userWithRole($slug, $attributes);
        $this->actingAs($user);

        return $user;
    }

    /**
     * Assert the response is the standard refusal: pop-up + redirect to the dashboard, nothing changed.
     */
    protected function assertDenied(mixed $response): void
    {
        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('toast.type', 'error');
        $response->assertSessionHas('toast.message', "You can't perform this operation");
    }
}
