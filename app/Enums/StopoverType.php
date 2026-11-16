<?php

namespace App\Enums;

enum StopoverType: string
{
    case Direct = 'direct';
    case WithStop = 'with_stop';

    public function label(): string
    {
        return $this === self::Direct ? 'Direct' : 'With stop';
    }
}
