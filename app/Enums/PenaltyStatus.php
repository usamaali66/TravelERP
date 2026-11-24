<?php

namespace App\Enums;

enum PenaltyStatus: string
{
    case Active = 'active';
    case Relieved = 'relieved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::Active => 'danger',
            self::Relieved => 'success',
            self::Cancelled => 'neutral',
        };
    }
}
