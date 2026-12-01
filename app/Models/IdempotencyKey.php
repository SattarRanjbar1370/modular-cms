<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'actor_type', 'actor_id', 'operation', 'request_hash', 'response_body', 'status_code', 'expires_at'])]
class IdempotencyKey extends Model
{
    protected function casts(): array
    {
        return ['response_body' => 'array', 'expires_at' => 'datetime'];
    }
}
