<?php

namespace App\Models;

class InvoiceCounter extends BaseModel
{
    public const BOOKING = 'booking';

    public const DRAFT = 'draft';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
