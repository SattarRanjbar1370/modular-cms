<?php

namespace App\Support;

final class IdentitySchema
{
    /**
     * Return the columns that must exist in the identity schema.
     *
     * @return array<string, list<string>>
     */
    public static function tables(): array
    {
        return [
            'users' => ['status', 'access_expires_at', 'last_login_at', 'last_login_ip', 'failed_login_count', 'suspended_at'],
            'roles' => ['name', 'slug', 'subject_type', 'is_system', 'is_owner_role'],
            'permissions' => ['slug', 'domain', 'action', 'is_owner_only', 'is_future'],
            'role_user' => ['user_id', 'role_id', 'effect', 'starts_at', 'ends_at'],
            'role_agent' => ['agent_id', 'role_id', 'effect', 'starts_at', 'ends_at'],
            'role_permissions' => ['role_id', 'permission_id', 'effect', 'starts_at', 'ends_at'],
            'user_permissions' => ['user_id', 'permission_id', 'effect', 'scope_json', 'starts_at', 'ends_at'],
            'agent_permissions' => ['agent_id', 'permission_id', 'effect', 'scope_json', 'starts_at', 'ends_at'],
            'agents' => ['identifier', 'name', 'description', 'provider', 'responsible_user_id', 'status', 'access_expires_at', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds', 'allowed_ips', 'last_used_at', 'suspended_at'],
            'api_tokens' => ['tokenable_type', 'tokenable_id', 'name', 'token_hash', 'abilities', 'resource_scopes', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds', 'allowed_ips', 'last_used_at', 'last_used_ip', 'expires_at', 'revoked_at', 'created_by_user_id'],
            'access_scopes' => ['subject_type', 'subject_id', 'api_token_id', 'resource_type', 'resource_id', 'actions', 'starts_at', 'ends_at'],
            'site_owners' => ['id', 'user_id'],
            'two_factor_authentications' => ['user_id', 'secret', 'recovery_codes', 'enabled_at', 'confirmed_at'],
            'sessions' => ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'],
            'password_reset_tokens' => ['email', 'token', 'created_at'],
            'security_events' => ['id', 'actor_type', 'actor_id', 'event', 'subject_type', 'subject_id', 'request_id', 'ip_address', 'user_agent', 'success', 'metadata'],
            'audit_logs' => ['id', 'actor_type', 'actor_id', 'action', 'target_type', 'target_id', 'request_id', 'metadata'],
        ];
    }
}
