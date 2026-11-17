<?php

namespace App\Policies;

class UserPolicy extends ScopedPolicy
{
    protected function feature(): string
    {
        return 'user';
    }
}
