<?php

namespace App\Enums;

enum AdvanceStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badge(): string
    {
        return $this === self::Open ? 'warning' : 'success';
    }
}
