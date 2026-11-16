<?php

namespace App\Enums;

enum PermissionSwitch: string
{
    case View = 'view';
    case Create = 'create';
    case Edit = 'edit';
    case Update = 'update';
    case Delete = 'delete';

    public function column(): string
    {
        return 'can_'.$this->value;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
