<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\RolePermission;
use App\Services\Access\PermissionService;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    private const LETTERS = ['V' => 'view', 'C' => 'create', 'E' => 'edit', 'U' => 'update', 'D' => 'delete'];

    /**
     * Seeds the five roles and the default grid (section 5.4).
     * The Creator always has every switch with scope "all". For the other roles only missing
     * rows are added, so changes made on the Role screen survive a re-seed.
     */
    public function run(): void
    {
        $permissions = app(PermissionService::class);
        $features = config('yourflights.features');

        foreach (config('yourflights.roles') as $slug => [$name, $scope, $grid]) {
            $role = Role::withoutEvents(fn () => Role::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_system' => $slug === Role::CREATOR]
            ));

            foreach ($features as $feature => [, , $used]) {
                if ($role->isCreator()) {
                    RolePermission::query()->updateOrCreate(
                        ['role_id' => $role->id, 'feature_key' => $feature],
                        [
                            'can_view' => in_array('view', $used, true),
                            'can_create' => in_array('create', $used, true),
                            'can_edit' => in_array('edit', $used, true),
                            'can_update' => in_array('update', $used, true),
                            'can_delete' => in_array('delete', $used, true),
                            'scope' => 'all',
                        ]
                    );

                    continue;
                }

                $letters = str_split((string) ($grid[$feature] ?? ''));
                $on = [];
                foreach (self::LETTERS as $letter => $switch) {
                    $on[$switch] = in_array($letter, $letters, true) && in_array($switch, $used, true);
                }

                RolePermission::query()->firstOrCreate(
                    ['role_id' => $role->id, 'feature_key' => $feature],
                    [
                        'can_view' => $on['view'],
                        'can_create' => $on['create'],
                        'can_edit' => $on['edit'],
                        'can_update' => $on['update'],
                        'can_delete' => $on['delete'],
                        'scope' => $scope,
                    ]
                );
            }

            $permissions->forget($role->id);
        }
    }
}
