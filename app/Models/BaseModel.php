<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Base for application models. Mass assignment is open because every write goes through
 * a Form Request (validated input only) and a service; nothing is filled from raw input.
 */
abstract class BaseModel extends Model
{
    /** @var list<string> */
    protected $guarded = [];
}
