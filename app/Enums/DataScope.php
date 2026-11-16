<?php

namespace App\Enums;

enum DataScope: string
{
    case Own = 'own';
    case Team = 'team';
    case All = 'all';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function reachesOthers(): bool
    {
        return $this !== self::Own;
    }
}
