<?php

namespace App\Traits;

use App\Models\User;
use App\Services\Access\ScopeResolver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data scope for list queries: `Model::query()->visibleTo($user, 'feature')`.
 *
 * The model names the column that holds the owning user in OWNER_COLUMN
 * (default: created_by) and its permission feature in SCOPE_FEATURE.
 */
trait VisibleToUser
{
    /**
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, ?string $feature = null): void
    {
        $ids = app(ScopeResolver::class)->userIds($user, $feature ?? static::scopeFeature());

        if ($ids === null) {
            return;
        }

        $query->whereIn($query->qualifyColumn(static::ownerColumn()), $ids);
    }

    public function isVisibleTo(User $user, ?string $feature = null): bool
    {
        $owner = $this->getAttribute(static::ownerColumn());

        return app(ScopeResolver::class)->covers(
            $user,
            $feature ?? static::scopeFeature(),
            $owner === null ? null : (int) $owner
        );
    }

    public static function ownerColumn(): string
    {
        return defined(static::class.'::OWNER_COLUMN') ? constant(static::class.'::OWNER_COLUMN') : 'created_by';
    }

    public static function scopeFeature(): string
    {
        return constant(static::class.'::SCOPE_FEATURE');
    }
}
