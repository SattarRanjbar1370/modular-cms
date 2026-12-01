<?php

namespace App\Models;

use Database\Factories\AgentFactory;
use Illuminate\Auth\Authenticatable as AuthenticatableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['identifier', 'name', 'description', 'provider', 'responsible_user_id', 'status', 'access_expires_at', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds', 'allowed_ips', 'suspended_at'])]
class Agent extends Model implements Authenticatable
{
    /** @use HasFactory<AgentFactory> */
    use AuthenticatableTrait, HasFactory;

    protected function casts(): array
    {
        return [
            'access_expires_at' => 'datetime',
            'allowed_ips' => 'array',
            'last_used_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_agent')->withPivot(['effect', 'starts_at', 'ends_at']);
    }

    public function apiTokens(): MorphMany
    {
        return $this->morphMany(ApiToken::class, 'tokenable');
    }

    public function isAccessActive(): bool
    {
        return $this->status === 'active'
            && $this->suspended_at === null
            && ($this->access_expires_at === null || $this->access_expires_at->isFuture());
    }
}
