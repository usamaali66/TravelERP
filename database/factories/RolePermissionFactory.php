<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * View-only access to the dashboard with own scope.
 *
 * @extends Factory<RolePermission>
 */
class RolePermissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => Role::factory(),
            'feature_key' => 'dashboard',
            'can_view' => true,
            'can_create' => false,
            'can_edit' => false,
            'can_update' => false,
            'can_delete' => false,
            'scope' => 'own',
        ];
    }
}
