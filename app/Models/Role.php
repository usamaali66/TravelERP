<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends BaseModel
{
    use Auditable, HasFactory;

    /** The owner role: all switches on, scope "all", cannot be edited, renamed or deleted. */
    public const CREATOR = 'creator';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<RolePermission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function isCreator(): bool
    {
        return $this->slug === self::CREATOR;
    }
}
