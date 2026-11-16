<?php

namespace App\Enums;

/**
 * Computed (never stored): green = completed, yellow = pending, red = overdue.
 */
enum FollowUpStatus: string
{
    case Green = 'green';
    case Yellow = 'yellow';
    case Red = 'red';

    public function label(): string
    {
        return match ($this) {
            self::Green => 'Completed',
            self::Yellow => 'Pending',
            self::Red => 'Overdue',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Green => 'success',
            self::Yellow => 'warning',
            self::Red => 'danger',
        };
    }
}
