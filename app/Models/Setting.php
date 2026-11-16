<?php

namespace App\Models;

use App\Traits\Auditable;

class Setting extends BaseModel
{
    use Auditable;

    public function auditLabel(): string
    {
        return (string) ($this->label ?: $this->key);
    }
}
