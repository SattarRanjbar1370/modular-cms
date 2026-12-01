<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'name', 'version', 'description', 'service_provider', 'status', 'config', 'is_core', 'installed_at'])]
class Module extends Model
{
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_core' => 'boolean',
            'installed_at' => 'datetime',
        ];
    }
}
