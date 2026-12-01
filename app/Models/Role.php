<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'slug', 'subject_type', 'description', 'is_system', 'is_owner_role'])]
class Role extends Model
{
    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'is_owner_role' => 'boolean'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user')->withPivot(['effect', 'starts_at', 'ends_at']);
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class, 'role_agent')->withPivot(['effect', 'starts_at', 'ends_at']);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot(['effect', 'starts_at', 'ends_at']);
    }
}
