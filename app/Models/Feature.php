<?php

namespace App\Models;

class Feature extends BaseModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['switches' => 'array'];
    }
}
