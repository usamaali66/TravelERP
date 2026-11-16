<?php

namespace App\Enums;

enum PenaltyTarget: string
{
    case Agent = 'agent';
    case Company = 'company';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
