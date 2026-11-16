<?php

namespace App\Services\Access;

use App\Enums\DataScope;
use App\Enums\PermissionSwitch;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The role grid: which switches a role has per feature, and its data scope.
 *
 * Grids are cached per role and the cache is cleared when a role is saved, so a role
 * change takes effect on the user's next request.
 */
class PermissionService
{
    /** @var array<int, array<string, array{view: bool, create: bool, edit: bool, update: bool, delete: bool, scope: string}>> */
    private array $loaded = [];

    public function allows(?User $user, string $feature, PermissionSwitch|string $switch): bool
    {
        if ($user === null || ! $user->is_active || $user->role_id === null) {
            return false;
        }

        $switch = $switch instanceof PermissionSwitch ? $switch : PermissionSwitch::from($switch);

        if (! in_array($switch->value, $this->switchesOf($feature), true)) {
            return false;
        }

        if ($user->isCreator()) {
            return true;
        }

        return $this->grid($user->role_id)[$feature][$switch->value] ?? false;
    }

    public function scope(?User $user, string $feature): DataScope
    {
        if ($user === null || $user->role_id === null) {
            return DataScope::Own;
        }

        if ($user->isCreator()) {
            return DataScope::All;
        }

        return DataScope::tryFrom($this->grid($user->role_id)[$feature]['scope'] ?? 'own') ?? DataScope::Own;
    }

    /**
     * Switches a feature actually uses (the others are disabled on the Role screen).
     *
     * @return list<string>
     */
    public function switchesOf(string $feature): array
    {
        return config("yourflights.features.{$feature}")[2] ?? [];
    }

    /**
     * @return array<string, array{view: bool, create: bool, edit: bool, update: bool, delete: bool, scope: string}>
     */
    public function grid(int $roleId): array
    {
        return $this->loaded[$roleId] ??= Cache::rememberForever($this->cacheKey($roleId), function () use ($roleId): array {
            $grid = [];
            foreach (RolePermission::query()->where('role_id', $roleId)->get() as $row) {
                $grid[$row->feature_key] = [
                    'view' => (bool) $row->can_view,
                    'create' => (bool) $row->can_create,
                    'edit' => (bool) $row->can_edit,
                    'update' => (bool) $row->can_update,
                    'delete' => (bool) $row->can_delete,
                    'scope' => $row->scope,
                ];
            }

            return $grid;
        });
    }

    /**
     * Apply the dependency rules (5.1) and drop switches a module does not use.
     *
     * @param  array<string, array<string, mixed>>  $input  feature => [view, create, edit, update, delete, scope]
     * @return array<string, array{view: bool, create: bool, edit: bool, update: bool, delete: bool, scope: string}>
     */
    public function normalize(array $input): array
    {
        $grid = [];

        foreach (array_keys(config('yourflights.features', [])) as $feature) {
            $used = $this->switchesOf($feature);
            $row = $input[$feature] ?? [];
            $on = [];
            foreach (PermissionSwitch::cases() as $switch) {
                $on[$switch->value] = in_array($switch->value, $used, true)
                    && filter_var($row[$switch->value] ?? false, FILTER_VALIDATE_BOOLEAN);
            }

            // Update needs Edit (the form must open before it can be saved).
            if ($on['update'] && in_array('edit', $used, true)) {
                $on['edit'] = true;
            }
            // Anything needs View (you cannot work on what you cannot see).
            if ($on['create'] || $on['edit'] || $on['update'] || $on['delete']) {
                $on['view'] = true;
            }

            $scope = DataScope::tryFrom((string) ($row['scope'] ?? 'own')) ?? DataScope::Own;
            $grid[$feature] = [...$on, 'scope' => $scope->value];
        }

        return $grid;
    }

    /**
     * Replace a role's grid in one transaction and clear its cache.
     *
     * @param  array<string, array<string, mixed>>  $input
     */
    public function saveGrid(Role $role, array $input): void
    {
        $grid = $this->normalize($input);

        DB::transaction(function () use ($role, $grid): void {
            foreach ($grid as $feature => $row) {
                RolePermission::query()->updateOrCreate(
                    ['role_id' => $role->id, 'feature_key' => $feature],
                    [
                        'can_view' => $row['view'],
                        'can_create' => $row['create'],
                        'can_edit' => $row['edit'],
                        'can_update' => $row['update'],
                        'can_delete' => $row['delete'],
                        'scope' => $row['scope'],
                    ]
                );
            }
        });

        $this->forget($role->id);
    }

    public function forget(int $roleId): void
    {
        unset($this->loaded[$roleId]);
        Cache::forget($this->cacheKey($roleId));
    }

    private function cacheKey(int $roleId): string
    {
        return "yf.role_grid.{$roleId}";
    }
}
