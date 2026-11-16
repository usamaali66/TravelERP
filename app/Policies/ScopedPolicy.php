<?php

namespace App\Policies;

use App\Enums\PermissionSwitch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Record layer (layer 2 of 3): the role must have the switch AND the record must be inside
 * the user's data scope (own / team / all). Extend it and name the feature.
 */
abstract class ScopedPolicy
{
    abstract protected function feature(): string;

    public function view(User $user, Model $record): bool
    {
        return $this->allowed($user, $record, PermissionSwitch::View);
    }

    public function edit(User $user, Model $record): bool
    {
        return $this->allowed($user, $record, PermissionSwitch::Edit);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->allowed($user, $record, PermissionSwitch::Update);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->allowed($user, $record, PermissionSwitch::Delete);
    }

    protected function allowed(User $user, Model $record, PermissionSwitch $switch): bool
    {
        return $user->canDo($this->feature(), $switch) && $this->inScope($user, $record);
    }

    protected function inScope(User $user, Model $record): bool
    {
        return method_exists($record, 'isVisibleTo') ? $record->isVisibleTo($user, $this->feature()) : true;
    }
}
