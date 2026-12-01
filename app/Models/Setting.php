<?php

namespace App\Models;

use App\Support\SettingKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['namespace', 'key', 'type', 'value', 'default_value', 'validation_rules', 'description', 'is_public', 'is_sensitive', 'is_protected'])]
#[Hidden(['value', 'default_value'])]
class Setting extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Setting $setting): void {
            SettingKey::assertNamespace((string) $setting->key, (string) $setting->namespace);
        });
    }

    protected function casts(): array
    {
        return [
            'validation_rules' => 'array',
            'is_public' => 'boolean',
            'is_sensitive' => 'boolean',
            'is_protected' => 'boolean',
        ];
    }
}
