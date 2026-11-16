<?php

namespace App\Enums;

enum PenaltyStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badge(): string
    {
        return $this === self::Active ? 'danger' : 'neutral';
    }
}
