<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'metadata' => 'array'];
    }
}
