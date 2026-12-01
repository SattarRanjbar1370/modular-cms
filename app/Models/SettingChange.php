<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['setting_id', 'namespace', 'key', 'actor_type', 'actor_id', 'action', 'old_value_hash', 'new_value_hash', 'old_value_present', 'new_value_present', 'metadata'])]
class SettingChange extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'old_value_present' => 'boolean',
            'new_value_present' => 'boolean',
            'metadata' => 'array',
        ];
    }
}
