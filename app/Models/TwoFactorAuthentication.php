<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'secret', 'recovery_codes', 'enabled_at', 'confirmed_at'])]
#[Hidden(['secret', 'recovery_codes'])]
class TwoFactorAuthentication extends Model
{
    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'recovery_codes' => 'encrypted:array', 'enabled_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
