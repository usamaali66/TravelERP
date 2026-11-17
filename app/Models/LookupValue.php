<?php

namespace App\Models;

use App\Support\Lookup;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LookupValue extends BaseModel
{
    use Auditable, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Lookup::flush());
        static::deleted(fn () => Lookup::flush());
    }

    public function auditLabel(): string
    {
        return $this->group.': '.$this->label;
    }
}
