<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Converted = 'converted';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::InProgress => 'In progress',
            self::Converted => 'Converted',
            self::Closed => 'Closed',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::New => 'info',
            self::InProgress => 'warning',
            self::Converted => 'success',
            self::Closed => 'neutral',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::New || $this === self::InProgress;
    }
}
