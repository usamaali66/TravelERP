<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Feature extends BaseModel
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['switches' => 'array'];
    }
}
