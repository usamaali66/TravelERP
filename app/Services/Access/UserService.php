<?php

namespace App\Services\Access;

use App\Models\HolidayAllowance;
use App\Models\LeaveBalance;
use App\Models\Role;
use App\Models\SecurityDeposit;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creating, changing and removing employees, with every safety rule in one place.
 */
class UserService
{
    public const STALE_MESSAGE = 'This profile was changed by someone else. Reload and try again.';

    /**
     * Create the user and, in the same transaction, their security-deposit account,
     * this year's holiday allowance and this year's leave balances.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): User
    {
        $this->guardRoleAssignment($actor, (int) $data['role_id']);

        return DB::transaction(function () use ($data): User {
            $user = User::query()->create($data);
            $this->ensureAccounts($user);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor, ?string $version = null): User
    {
        if ($version !== null && $user->updated_at !== null && $version !== (string) $user->updated_at->timestamp) {
            throw ValidationException::withMessages(['version' => self::STALE_MESSAGE]);
        }

        $newRoleId = array_key_exists('role_id', $data) ? (int) $data['role_id'] : (int) $user->role_id;

        if ($newRoleId !== (int) $user->role_id) {
            if ($actor->is($user)) {
                throw ValidationException::withMessages(['role_id' => 'You cannot change your own role.']);
            }
            $this->guardRoleAssignment($actor, $newRoleId);
            $this->guardLastCreator($user, 'demoted');
        }

        if (array_key_exists('is_active', $data) && ! $data['is_active'] && $user->is_active) {
            $this->guardDeactivation($user, $actor);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        return DB::transaction(function () use ($user, $data): User {
            $user->fill($data)->save();
            $this->ensureAccounts($user);

            return $user;
        });
    }

    public function setActive(User $user, bool $active, User $actor): void
    {
        if (! $active) {
            $this->guardDeactivation($user, $actor);
        }

        $user->forceFill(['is_active' => $active])->save();
    }

    /**
     * Admin sets a new password. The forced change at the next sign-in is switched off for now.
     */
    public function resetPassword(User $user, string $password): void
    {
        // $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
    }

    /**
     * Soft delete. Blocked for the first admin, the last user, the last Creator and yourself.
     */
    public function delete(User $user, User $actor): void
    {
        if ($reason = $this->deleteBlocker($user, $actor)) {
            throw ValidationException::withMessages(['user' => $reason]);
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill(['is_active' => false])->saveQuietly();
            $user->delete();
        });
    }

    /**
     * Why this user cannot be deleted, or null when deletion is allowed.
     */
    public function deleteBlocker(User $user, User $actor): ?string
    {
        return match (true) {
            $actor->is($user) => 'You cannot delete your own account.',
            (int) $user->id === (int) User::query()->withTrashed()->min('id') => 'The first admin cannot be deleted.',
            User::query()->count() <= 1 => 'The last user cannot be deleted.',
            $this->isLastCreator($user) => 'The last Creator cannot be deleted.',
            default => null,
        };
    }

    /**
     * Security-deposit account, holiday allowance and leave balances for the current year.
     * Safe to call again: nothing is duplicated or overwritten.
     */
    public function ensureAccounts(User $user, ?int $year = null): void
    {
        $year ??= (int) company_today()->year;

        SecurityDeposit::query()->firstOrCreate(['user_id' => $user->id], ['balance' => 0]);

        HolidayAllowance::query()->firstOrCreate(
            ['user_id' => $user->id, 'year' => $year],
            ['total_days' => (int) $user->holiday_days, 'remaining_days' => (int) $user->holiday_days]
        );

        LeaveBalance::query()->firstOrCreate(
            ['user_id' => $user->id, 'year' => $year],
            [
                'planned_total' => Settings::int('leave_planned_days', 6),
                'emergency_total' => Settings::int('leave_emergency_days', 6),
            ]
        );
    }

    public function isLastCreator(User $user): bool
    {
        if (! $user->isCreator()) {
            return false;
        }

        return User::query()
            ->where('id', '!=', $user->id)
            ->where('is_active', true)
            ->whereHas('role', fn ($role) => $role->where('slug', Role::CREATOR))
            ->doesntExist();
    }

    /**
     * Only a Creator may hand out the Creator role.
     */
    private function guardRoleAssignment(?User $actor, int $roleId): void
    {
        $role = Role::query()->find($roleId);

        if ($role?->isCreator() && $actor !== null && ! $actor->isCreator()) {
            throw ValidationException::withMessages(['role_id' => 'Only a Creator can assign the Creator role.']);
        }
    }

    private function guardLastCreator(User $user, string $action): void
    {
        if ($this->isLastCreator($user)) {
            throw ValidationException::withMessages(['role_id' => "The last Creator cannot be {$action}."]);
        }
    }

    private function guardDeactivation(User $user, User $actor): void
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate yourself.']);
        }

        if ($this->isLastCreator($user)) {
            throw ValidationException::withMessages(['is_active' => 'The last Creator cannot be deactivated.']);
        }
    }
}
