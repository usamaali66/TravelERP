<?php

namespace App\Enums;

enum PaymentType: string
{
    case Full = 'full';
    case Partial = 'partial';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
