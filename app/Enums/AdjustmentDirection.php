<?php

namespace App\Enums;

/**
 * Whether a supplier adjustment makes the amount owed to the supplier bigger or smaller.
 */
enum AdjustmentDirection: string
{
    case Increase = 'increase';
    case Decrease = 'decrease';

    public function label(): string
    {
        return $this === self::Increase ? 'Increases amount owed' : 'Decreases amount owed';
    }
}
