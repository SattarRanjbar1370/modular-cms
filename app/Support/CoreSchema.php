<?php

namespace App\Support;

final class CoreSchema
{
    /** @return array<string, list<string>> */
    public static function tables(): array
    {
        return [
            'settings' => ['namespace', 'key', 'type', 'value', 'default_value', 'validation_rules', 'description', 'is_public', 'is_sensitive', 'is_protected'],
            'setting_changes' => ['setting_id', 'namespace', 'key', 'actor_type', 'actor_id', 'action', 'old_value_hash', 'new_value_hash', 'old_value_present', 'new_value_present', 'metadata'],
            'modules' => ['slug', 'name', 'version', 'description', 'service_provider', 'status', 'config', 'is_core', 'installed_at'],
        ];
    }
}
