<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['slug', 'domain', 'action', 'description', 'is_owner_only', 'is_future'])]
class Permission extends Model
{
    protected function casts(): array
    {
        return ['is_owner_only' => 'boolean', 'is_future' => 'boolean'];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions')->withPivot(['effect', 'starts_at', 'ends_at']);
    }
}
