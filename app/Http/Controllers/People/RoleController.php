<?php

namespace App\Http\Controllers\People;

use App\Enums\DataScope;
use App\Enums\PermissionSwitch;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveRoleRequest;
use App\Models\Role;
use App\Services\Access\PermissionService;
use App\Services\Access\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The Role screen: a module × switch grid with a data scope per module.
 */
class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roles,
        private readonly PermissionService $permissions,
    ) {}

    public function index(): View
    {
        return view('people.roles.index', [
            'roles' => Role::query()->withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Role, []);
    }

    public function store(SaveRoleRequest $request): RedirectResponse
    {
        $this->roles->create($request->validated('name'), $request->validated('grid', []));

        return $this->done('people.roles.index', 'Role added');
    }

    public function edit(int $id): View|RedirectResponse
    {
        $role = Role::query()->findOrFail($id);

        if ($role->isCreator()) {
            return redirect()->route('people.roles.index')->with('toast', ['type' => 'error', 'message' => RoleService::CREATOR_LOCKED]);
        }

        return $this->form($role, $this->permissions->grid($role->id));
    }

    public function update(SaveRoleRequest $request, int $id): RedirectResponse
    {
        $role = Role::query()->findOrFail($id);

        if ($role->isCreator()) {
            return redirect()->route('people.roles.index')->with('toast', ['type' => 'error', 'message' => RoleService::CREATOR_LOCKED]);
        }

        $this->roles->update($role, $request->validated('name'), $request->validated('grid', []));

        return $this->done('people.roles.index', 'Role updated');
    }

    public function delete(int $id): View
    {
        $role = Role::query()->withCount('users')->findOrFail($id);

        return view('crud.delete', [
            'routeBase' => 'people.roles',
            'singular' => 'Role',
            'plural' => 'Roles',
            'titleAttribute' => 'name',
            'record' => $role,
            'blocked' => $this->roles->deleteBlocker($role),
            'summary' => ['Role' => $role->name, 'Users' => (string) $role->users_count],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $role = Role::query()->findOrFail($id);

        if ($reason = $this->roles->deleteBlocker($role)) {
            return redirect()->route('people.roles.delete', $role->id)->with('toast', ['type' => 'error', 'message' => $reason]);
        }

        $this->roles->delete($role);

        return $this->done('people.roles.index', 'Role deleted');
    }

    /**
     * @param  array<string, array<string, mixed>>  $grid
     */
    private function form(Role $role, array $grid): View
    {
        $groups = [];
        foreach (config('yourflights.features') as $key => [$label, $group, $switches]) {
            $groups[$group][$key] = ['label' => $label, 'switches' => $switches];
        }

        return view('people.roles.form', [
            'role' => $role,
            'grid' => $grid,
            'groups' => $groups,
            'switches' => PermissionSwitch::cases(),
            'scopes' => DataScope::cases(),
        ]);
    }
}
