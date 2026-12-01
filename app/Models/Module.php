<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'name', 'version', 'description', 'service_provider', 'status', 'config', 'dependencies', 'minimum_core_version', 'permissions', 'settings', 'services', 'events', 'health_status', 'health_details', 'is_core', 'installed_at'])]
class Module extends Model
{
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'dependencies' => 'array',
            'permissions' => 'array',
            'settings' => 'array',
            'services' => 'array',
            'events' => 'array',
            'health_details' => 'array',
            'is_core' => 'boolean',
            'installed_at' => 'datetime',
        ];
    }
}
