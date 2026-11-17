<?php

namespace App\Models;

use App\Support\Settings;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Setting extends BaseModel
{
    use Auditable, HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => Settings::flush());
        static::deleted(fn () => Settings::flush());
    }

    public function auditLabel(): string
    {
        return (string) ($this->label ?: $this->key);
    }
}
