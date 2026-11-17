<?php

namespace App\Services\Access;

use App\Models\Role;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Roles and their permission grid. The Creator role is locked; a role with users cannot be deleted.
 */
class RoleService
{
    public const CREATOR_LOCKED = 'The Creator role cannot be edited or deleted.';

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $grid
     */
    public function create(string $name, array $grid): Role
    {
        return DB::transaction(function () use ($name, $grid): Role {
            $role = Role::withoutEvents(fn () => Role::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'is_system' => false,
            ]));

            $this->permissions->saveGrid($role, $grid);
            $this->audit->record('created', $role, null, ['name' => $name, 'grid' => $this->compact($this->permissions->grid($role->id))]);

            return $role;
        });
    }

    /**
     * Save the name and the whole grid in one transaction, clear the cache and audit old → new.
     *
     * @param  array<string, array<string, mixed>>  $grid
     */
    public function update(Role $role, string $name, array $grid): Role
    {
        $this->guardCreator($role);

        return DB::transaction(function () use ($role, $name, $grid): Role {
            $oldName = $role->name;
            $before = $this->compact($this->permissions->grid($role->id));

            Role::withoutEvents(fn () => $role->update(['name' => $name]));
            $this->permissions->saveGrid($role, $grid);

            $after = $this->compact($this->permissions->grid($role->id));
            $changedOld = array_diff_assoc($before, $after);
            $changedNew = array_diff_assoc($after, $before);

            if ($oldName !== $name) {
                $changedOld['name'] = $oldName;
                $changedNew['name'] = $name;
            }

            if ($changedNew !== [] || $changedOld !== []) {
                $this->audit->record('updated', $role, $changedOld, $changedNew);
            }

            return $role;
        });
    }

    public function delete(Role $role): void
    {
        if ($reason = $this->deleteBlocker($role)) {
            throw ValidationException::withMessages(['role' => $reason]);
        }

        DB::transaction(function () use ($role): void {
            $role->permissions()->delete();
            $role->delete();
        });

        $this->permissions->forget($role->id);
    }

    public function deleteBlocker(Role $role): ?string
    {
        if ($role->isCreator()) {
            return self::CREATOR_LOCKED;
        }

        $users = $role->users()->count();

        return $users > 0 ? "Move {$users} ".Str::plural('user', $users).' to another role first.' : null;
    }

    public function guardCreator(Role $role): void
    {
        if ($role->isCreator()) {
            throw ValidationException::withMessages(['role' => self::CREATOR_LOCKED]);
        }
    }

    /**
     * "booking" => "VCEU·team": compact, readable form of a grid for the audit trail.
     *
     * @param  array<string, array<string, mixed>>  $grid
     * @return array<string, string>
     */
    private function compact(array $grid): array
    {
        $compact = [];
        foreach ($grid as $feature => $row) {
            $letters = ($row['view'] ? 'V' : '').($row['create'] ? 'C' : '').($row['edit'] ? 'E' : '').($row['update'] ? 'U' : '').($row['delete'] ? 'D' : '');
            $compact[$feature] = ($letters === '' ? 'none' : $letters).'·'.$row['scope'];
        }

        return $compact;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $n = 2;

        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
