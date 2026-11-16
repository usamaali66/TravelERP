<?php

namespace App\Enums;

enum BankLineStatus: string
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Unmatched => 'Unmatched statement line',
            self::Matched => 'Matched',
            self::Disputed => 'Disputed',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Unmatched => 'warning',
            self::Matched => 'success',
            self::Disputed => 'danger',
        };
    }
}
