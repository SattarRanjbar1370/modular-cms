<?php

declare(strict_types=1);

namespace Installer\Database;

final class SchemaContract
{
    /** @return array<int, array<string, list<string>>> */
    public static function versions(): array
    {
        return [
            1 => [
                'users' => ['id', 'name', 'email', 'password', 'status'],
                'roles' => ['id', 'name', 'slug'],
                'permissions' => ['id', 'slug', 'domain', 'action'],
                'agents' => ['id', 'identifier', 'name', 'status'],
                'role_permissions' => ['role_id', 'permission_id', 'effect'],
                'role_user' => ['user_id', 'role_id', 'effect'],
                'role_agent' => ['agent_id', 'role_id', 'effect'],
                'user_permissions' => ['user_id', 'permission_id', 'effect'],
                'agent_permissions' => ['agent_id', 'permission_id', 'effect'],
                'site_owners' => ['id', 'user_id'],
                'api_tokens' => ['id', 'tokenable_type', 'tokenable_id', 'token_hash', 'abilities'],
                'access_scopes' => ['id', 'subject_type', 'subject_id', 'resource_type', 'actions'],
                'two_factor_authentications' => ['id', 'user_id', 'secret', 'recovery_codes'],
                'password_reset_tokens' => ['email', 'token'],
                'sessions' => ['id', 'payload', 'last_activity'],
                'security_events' => ['id', 'event', 'success', 'created_at'],
                'audit_logs' => ['id', 'action'],
            ],
            2 => [
                'settings' => ['id', 'namespace', 'key', 'type', 'value', 'is_public', 'is_sensitive', 'is_protected'],
                'setting_changes' => ['id', 'namespace', 'key', 'action'],
                'modules' => ['id', 'slug', 'name', 'version', 'status', 'is_core'],
            ],
            3 => [
                'categories' => ['id', 'name', 'slug'],
                'tags' => ['id', 'name', 'slug'],
                'posts' => ['id', 'title', 'slug', 'body', 'status', 'lock_version'],
                'pages' => ['id', 'title', 'slug', 'body', 'status', 'lock_version'],
                'category_post' => ['post_id', 'category_id'],
                'post_tag' => ['post_id', 'tag_id'],
                'content_revisions' => ['id', 'revisionable_type', 'revisionable_id', 'version', 'snapshot'],
                'idempotency_keys' => ['id', 'key', 'actor_type', 'actor_id', 'operation', 'request_hash'],
            ],
            4 => [
                'posts' => ['revision_version'],
                'pages' => ['revision_version'],
            ],
            5 => [
                'modules' => ['dependencies', 'minimum_core_version', 'permissions', 'settings', 'services', 'events', 'health_status', 'health_details'],
            ],
        ];
    }

    /** @return list<string> */
    public static function allTables(): array
    {
        $tables = [];
        foreach (self::versions() as $version) {
            foreach (array_keys($version) as $table) {
                $tables[$table] = true;
            }
        }

        return array_keys($tables);
    }

    /** @return list<string> */
    public static function missingForVersion(int $version, array $tables, array $columns): array
    {
        $missing = [];
        foreach (self::versions()[$version] ?? [] as $table => $requiredColumns) {
            if (! in_array($table, $tables, true)) {
                $missing[] = $table;

                continue;
            }
            foreach ($requiredColumns as $column) {
                if (! in_array($column, $columns[$table] ?? [], true)) {
                    $missing[] = $table.'.'.$column;
                }
            }
        }

        return $missing;
    }

    /** @return list<string> */
    public static function missingForExistingTables(array $tables, array $columns): array
    {
        $missing = [];
        foreach (self::versions() as $versionNumber => $version) {
            if ($versionNumber > 3) {
                continue;
            }
            foreach ($version as $table => $requiredColumns) {
                if (! in_array($table, $tables, true)) {
                    continue;
                }
                foreach ($requiredColumns as $column) {
                    if (! in_array($column, $columns[$table] ?? [], true)) {
                        $missing[] = $table.'.'.$column;
                    }
                }
            }
        }

        return array_values(array_unique($missing));
    }
}
