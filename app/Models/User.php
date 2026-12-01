<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'status', 'access_expires_at', 'last_login_at', 'last_login_ip', 'failed_login_count', 'suspended_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'access_expires_at' => 'datetime', 'last_login_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withPivot(['effect', 'starts_at', 'ends_at']);
    }

    public function apiTokens(): MorphMany
    {
        return $this->morphMany(ApiToken::class, 'tokenable');
    }

    public function twoFactorAuthentication(): HasOne
    {
        return $this->hasOne(TwoFactorAuthentication::class);
    }

    public function ownerRecord(): HasOne
    {
        return $this->hasOne(SiteOwner::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(DatabaseSession::class);
    }

    public function isAccessActive(): bool
    {
        return $this->status === 'active'
            && $this->suspended_at === null
            && ($this->access_expires_at === null || $this->access_expires_at->isFuture());
    }
}
