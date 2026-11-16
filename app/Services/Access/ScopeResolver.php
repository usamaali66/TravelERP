<?php

namespace App\Services\Access;

use App\Enums\DataScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turns a user's data scope for a feature into the list of user ids whose records they may see.
 *
 * own  = just the user; team = the user plus everyone who reports to them (nested teams);
 * all  = everybody (null, meaning "no restriction").
 */
class ScopeResolver
{
    /** @var array<int, list<int>> */
    private array $teamCache = [];

    public function __construct(private readonly PermissionService $permissions) {}

    /**
     * @return list<int>|null null = unrestricted
     */
    public function userIds(User $user, string $feature): ?array
    {
        return $this->userIdsForScope($user, $this->permissions->scope($user, $feature));
    }

    /**
     * @return list<int>|null null = unrestricted
     */
    public function userIdsForScope(User $user, DataScope $scope): ?array
    {
        return match ($scope) {
            DataScope::All => null,
            DataScope::Team => $this->teamIds($user),
            DataScope::Own => [$user->id],
        };
    }

    /**
     * The user and everyone below them in the reports-to tree.
     *
     * @return list<int>
     */
    public function teamIds(User $user): array
    {
        if (isset($this->teamCache[$user->id])) {
            return $this->teamCache[$user->id];
        }

        $ids = [$user->id];
        $frontier = [$user->id];

        // Breadth-first walk; the "seen" check also protects against accidental cycles.
        while ($frontier !== []) {
            $children = DB::table('users')
                ->whereIn('reports_to_id', $frontier)
                ->whereNotIn('id', $ids)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $ids = [...$ids, ...$children];
            $frontier = $children;
        }

        return $this->teamCache[$user->id] = array_values(array_unique($ids));
    }

    /**
     * May $user see a record owned by $ownerId under the given feature?
     */
    public function covers(User $user, string $feature, ?int $ownerId): bool
    {
        $ids = $this->userIds($user, $feature);

        if ($ids === null) {
            return true;
        }

        return $ownerId !== null && in_array($ownerId, $ids, true);
    }

    public function forgetTeams(): void
    {
        $this->teamCache = [];
    }
}
