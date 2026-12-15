<?php

namespace App\Http\Controllers\People;

use App\Enums\PermissionSwitch;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResetUserPasswordRequest;
use App\Http\Requests\SaveUserRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\PermissionService;
use App\Services\Access\UserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * User management (section 5.6): list, add, edit, change role, activate/deactivate,
 * reset password, delete, effective permissions.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserService $users,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        [$sort, $direction] = $this->sorting($request, ['name', 'email', 'joining_date', 'last_seen_at', 'created_at'], 'name', 'asc');

        $users = User::query()
            ->visibleTo($this->user())
            ->with(['role', 'department', 'designation', 'manager'])
            ->when(trim((string) $request->query('q')) !== '', function (Builder $query) use ($request): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%';
                $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->when($request->filled('role'), fn (Builder $query) => $query->where('role_id', (int) $request->query('role')))
            ->when($request->filled('department'), fn (Builder $query) => $query->where('department_id', (int) $request->query('department')))
            ->when($request->filled('manager'), fn (Builder $query) => $query->where('reports_to_id', (int) $request->query('manager')))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $request->query('status') === 'active'))
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return view('people.users.index', [
            'users' => $users,
            'roles' => Role::query()->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'managers' => User::query()->visibleTo($this->user())->whereHas('reports')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new User(['is_active' => true, 'shift_start' => '09:00', 'shift_end' => '18:00']));
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $data = $this->payload($request);
        $data['is_active'] = $request->boolean('is_active', true);

        $user = $this->users->create($data, $this->user());

        return $this->done('people.users.show', 'User added', ['id' => $user->id]);
    }

    public function show(int $id): View
    {
        $user = $this->find($id, 'view');
        $user->load(['role', 'department', 'designation', 'manager', 'reports.role', 'securityDeposit']);

        $features = [];
        foreach (config('yourflights.features') as $key => [$label, $group, $switches]) {
            $allowed = [];
            foreach (PermissionSwitch::cases() as $switch) {
                $allowed[$switch->value] = in_array($switch->value, $switches, true) ? $this->permissions->allows($user, $key, $switch) : null;
            }
            $features[$group][$key] = ['label' => $label, 'switches' => $allowed, 'scope' => $this->permissions->scope($user, $key)];
        }

        return view('people.users.show', [
            'user' => $user,
            'features' => $features,
            'switches' => PermissionSwitch::cases(),
            'history' => AuditLog::query()
                ->where('auditable_type', $user->getMorphClass())
                ->where('auditable_id', $user->id)
                ->latest('id')
                ->limit(50)
                ->get(),
            'logins' => $user->loginHistories()->latest('logged_in_at')->limit(10)->get(),
            'deleteBlocker' => $this->users->deleteBlocker($user, $this->user()),
        ]);
    }

    public function edit(int $id): View
    {
        return $this->form($this->find($id, 'edit'));
    }

    public function update(SaveUserRequest $request, int $id): RedirectResponse
    {
        $user = $this->find($id, 'update');
        $data = $this->payload($request, $user);

        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $this->users->update($user, $data, $this->user(), $request->input('version'));

        return $this->done('people.users.show', 'User updated', ['id' => $user->id]);
    }

    /**
     * Activate / deactivate. An inactive user cannot sign in but stays in history and reports.
     */
    public function toggle(int $id): RedirectResponse
    {
        $user = $this->find($id, 'update');
        $this->users->setActive($user, ! $user->is_active, $this->user());

        return $this->done('people.users.show', $user->is_active ? 'User activated' : 'User deactivated', ['id' => $user->id]);
    }

    /**
     * The Creator sets a new password. Passwords are never shown.
     */
    public function password(ResetUserPasswordRequest $request, int $id): RedirectResponse
    {
        abort_unless($this->user()->canSetPasswords(), 403);

        $user = $this->find($id, 'update');
        $this->users->resetPassword($user, $request->validated('password'));

        // return $this->done('people.users.show', 'Password reset. The user must change it at the next sign-in.', ['id' => $user->id]);
        return $this->done('people.users.show', 'Password updated', ['id' => $user->id]);
    }

    public function delete(int $id): View
    {
        $user = $this->find($id, 'delete');

        return view('crud.delete', [
            'routeBase' => 'people.users',
            'singular' => 'User',
            'plural' => 'Users',
            'titleAttribute' => 'name',
            'record' => $user,
            'blocked' => $this->users->deleteBlocker($user, $this->user()),
            'summary' => [
                'Name' => $user->name,
                'E-mail' => $user->email,
                'Role' => (string) $user->role?->name,
                'What happens' => 'The person can no longer sign in. Their bookings, salary slips and history stay.',
            ],
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $user = $this->find($id, 'delete');

        if ($reason = $this->users->deleteBlocker($user, $this->user())) {
            return redirect()->route('people.users.delete', $user->id)->with('toast', ['type' => 'error', 'message' => $reason]);
        }

        $this->users->delete($user, $this->user());

        return $this->done('people.users.index', 'User deleted');
    }

    /**
     * Finds the user and checks the switch plus the data scope (record layer).
     */
    private function find(int $id, string $ability): User
    {
        $user = User::query()->findOrFail($id);
        Gate::authorize($ability, $user);

        return $user;
    }

    private function form(User $user): View
    {
        $actor = $this->user();

        return view('people.users.form', [
            'user' => $user,
            // Only a Creator may hand out the Creator role.
            'roles' => Role::query()
                ->when(! $actor->isCreator(), fn (Builder $query) => $query->where('slug', '!=', Role::CREATOR))
                ->orderBy('name')
                ->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id'),
            // People whose role works with a team (Team Manager, Team Leader or any role with scope "team"), plus the current manager.
            'managers' => User::query()
                ->active()
                ->with('role')
                ->where(fn (Builder $query) => $query
                    ->whereHas('role.permissions', fn (Builder $permission) => $permission->where('scope', 'team'))
                    ->when($user->reports_to_id !== null, fn (Builder $current) => $current->orWhere('id', $user->reports_to_id)))
                ->when($user->exists, fn (Builder $query) => $query->where('id', '!=', $user->id))
                ->orderBy('name')
                ->get()
                ->mapWithKeys(fn (User $manager): array => [$manager->id => $manager->name.' ('.$manager->role?->name.')']),
            'isSelf' => $user->exists && $actor->is($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SaveUserRequest $request, ?User $user = null): array
    {
        $data = $request->safe()->except(['photo', 'version', 'is_active']);
        $data['security_amount'] = $data['security_amount'] ?? 0;
        $data['holiday_days'] = $data['holiday_days'] ?? 0;

        if ($request->hasFile('photo')) {
            if ($user?->photo_path) {
                Storage::disk('local')->delete($user->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('photos', 'local');
        }

        return $data;
    }
}
