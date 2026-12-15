<?php

declare(strict_types=1);

namespace Installer\Database;

final class SchemaContract
{
    private const NO_DEFAULT = '__NO_DEFAULT__';

    /** @return array<int, array<string, list<string>>> */
    public static function versions(): array
    {
        return [
            1 => [
                'users' => ['id', 'name', 'email', 'email_verified_at', 'password', 'remember_token', 'status', 'access_expires_at', 'last_login_at', 'last_login_ip', 'failed_login_count', 'suspended_at', 'created_at', 'updated_at'],
                'roles' => ['id', 'name', 'slug', 'subject_type', 'description', 'is_system', 'is_owner_role', 'created_at', 'updated_at'],
                'permissions' => ['id', 'slug', 'domain', 'action', 'description', 'is_owner_only', 'is_future', 'created_at', 'updated_at'],
                'agents' => ['id', 'identifier', 'name', 'description', 'provider', 'responsible_user_id', 'status', 'access_expires_at', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds', 'allowed_ips', 'last_used_at', 'suspended_at', 'created_at', 'updated_at'],
                'role_permissions' => ['role_id', 'permission_id', 'effect', 'starts_at', 'ends_at'],
                'role_user' => ['user_id', 'role_id', 'effect', 'starts_at', 'ends_at'],
                'role_agent' => ['agent_id', 'role_id', 'effect', 'starts_at', 'ends_at'],
                'user_permissions' => ['user_id', 'permission_id', 'effect', 'scope_json', 'starts_at', 'ends_at', 'created_at', 'updated_at'],
                'agent_permissions' => ['agent_id', 'permission_id', 'effect', 'scope_json', 'starts_at', 'ends_at', 'created_at', 'updated_at'],
                'site_owners' => ['id', 'user_id', 'created_at', 'updated_at'],
                'api_tokens' => ['id', 'tokenable_type', 'tokenable_id', 'name', 'token_hash', 'abilities', 'resource_scopes', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds', 'allowed_ips', 'last_used_at', 'last_used_ip', 'expires_at', 'revoked_at', 'created_by_user_id', 'created_at', 'updated_at'],
                'access_scopes' => ['id', 'subject_type', 'subject_id', 'api_token_id', 'resource_type', 'resource_id', 'actions', 'starts_at', 'ends_at', 'created_at', 'updated_at'],
                'two_factor_authentications' => ['id', 'user_id', 'secret', 'recovery_codes', 'enabled_at', 'confirmed_at', 'created_at', 'updated_at'],
                'password_reset_tokens' => ['email', 'token', 'created_at'],
                'sessions' => ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'],
                'security_events' => ['id', 'actor_type', 'actor_id', 'event', 'subject_type', 'subject_id', 'request_id', 'ip_address', 'user_agent', 'success', 'metadata', 'created_at'],
                'audit_logs' => ['id', 'actor_type', 'actor_id', 'action', 'target_type', 'target_id', 'request_id', 'metadata', 'created_at', 'updated_at'],
            ],
            2 => [
                'settings' => ['id', 'namespace', 'key', 'type', 'value', 'default_value', 'validation_rules', 'description', 'is_public', 'is_sensitive', 'is_protected', 'created_at', 'updated_at'],
                'setting_changes' => ['id', 'setting_id', 'namespace', 'key', 'actor_type', 'actor_id', 'action', 'old_value_hash', 'new_value_hash', 'old_value_present', 'new_value_present', 'metadata', 'created_at'],
                'modules' => ['id', 'slug', 'name', 'version', 'description', 'service_provider', 'status', 'config', 'is_core', 'installed_at', 'created_at', 'updated_at'],
            ],
            3 => [
                'categories' => ['id', 'name', 'slug', 'description', 'parent_id', 'lock_version', 'created_at', 'updated_at', 'deleted_at'],
                'tags' => ['id', 'name', 'slug', 'description', 'lock_version', 'created_at', 'updated_at', 'deleted_at'],
                'posts' => ['id', 'title', 'slug', 'excerpt', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'comments_enabled', 'is_featured', 'published_at', 'scheduled_at', 'lock_version', 'created_at', 'updated_at', 'deleted_at'],
                'pages' => ['id', 'title', 'slug', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'is_homepage', 'show_in_navigation', 'sort_order', 'parent_id', 'published_at', 'scheduled_at', 'lock_version', 'created_at', 'updated_at', 'deleted_at'],
                'category_post' => ['post_id', 'category_id'],
                'post_tag' => ['post_id', 'tag_id'],
                'content_revisions' => ['id', 'revisionable_type', 'revisionable_id', 'version', 'snapshot', 'change_summary', 'editor_type', 'editor_id', 'created_at'],
                'idempotency_keys' => ['id', 'key', 'actor_type', 'actor_id', 'operation', 'request_hash', 'response_body', 'status_code', 'expires_at', 'created_at', 'updated_at'],
            ],
            4 => [
                'posts' => ['revision_version'],
                'pages' => ['revision_version'],
            ],
            5 => [
                'modules' => ['dependencies', 'minimum_core_version', 'permissions', 'settings', 'services', 'events', 'health_status', 'health_details'],
            ],
            6 => [
                'categories' => ['meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'],
                'tags' => ['meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'],
                'posts' => ['meta_robots', 'og_title', 'og_description', 'og_image_url'],
                'pages' => ['meta_robots', 'og_title', 'og_description', 'og_image_url'],
                'content_slug_redirects' => ['id', 'content_type', 'content_id', 'old_slug', 'target_slug', 'created_at', 'updated_at'],
            ],
            7 => [
                'media_assets' => ['id', 'owner_type', 'owner_id', 'checksum', 'original_name', 'mime_type', 'size', 'optimized_size', 'width', 'height', 'storage_path', 'original_path', 'thumbnail_path', 'title', 'description', 'alt_text', 'category', 'visibility', 'created_at', 'updated_at'],
                'media_usages' => ['id', 'media_id', 'resource_type', 'resource_id', 'field', 'created_at', 'updated_at'],
            ],
            8 => [
                'galleries' => ['id', 'title', 'description', 'featured_media_id', 'display_mode', 'columns', 'lightbox', 'created_at', 'updated_at'],
                'gallery_items' => ['id', 'gallery_id', 'media_id', 'position', 'title', 'description', 'alt_text', 'created_at', 'updated_at'],
                'gallery_usages' => ['id', 'gallery_id', 'resource_type', 'resource_id', 'field', 'created_at', 'updated_at'],
            ],
            9 => [
                'media_assets' => ['id'],
            ],
            10 => [
                'comments' => ['id', 'content_type', 'content_id', 'parent_id', 'author_type', 'author_id', 'guest_name', 'guest_email', 'body', 'status', 'report_count', 'moderated_at', 'moderated_by_type', 'moderated_by_id', 'created_at', 'updated_at', 'deleted_at'],
                'comment_reports' => ['id', 'comment_id', 'reporter_type', 'reporter_id', 'reason', 'source_hash', 'created_at', 'updated_at'],
                'messages' => ['id', 'sender_name', 'sender_email', 'subject', 'body', 'status', 'assigned_type', 'assigned_id', 'source_ip_hash', 'replied_at', 'archived_at', 'created_at', 'updated_at'],
                'message_replies' => ['id', 'message_id', 'author_type', 'author_id', 'body', 'delivery_status', 'sent_at', 'created_at', 'updated_at'],
                'message_events' => ['id', 'message_id', 'actor_type', 'actor_id', 'action', 'metadata', 'created_at'],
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

    /**
     * @param  array<string, list<string>|array<string, array<string, mixed>>>  $columns
     * @param  array<string, array<string, array{unique:bool,columns:list<string>}>>  $indexes
     * @param  array<string, array<string, array{columns:list<string>,referenced_table:string,referenced_columns:list<string>,on_delete:string}>>  $foreignKeys
     * @param  array<string, array<string, string>>  $checks
     * @param  array<string, array{engine:string,collation:string}>  $tableMetadata
     * @return list<string>
     */
    public static function missingForVersion(int $version, array $tables, array $columns, array $indexes = [], array $foreignKeys = [], array $checks = [], array $tableMetadata = []): array
    {
        $missing = [];
        foreach (self::versions()[$version] ?? [] as $table => $requiredColumns) {
            if (! in_array($table, $tables, true)) {
                $missing[] = $table;

                continue;
            }
            $missing = array_merge($missing, self::validateTable($table, $requiredColumns, $columns, $indexes, $foreignKeys, $checks, $tableMetadata));
        }
        if ($version === 9 && ! self::hasIndex($indexes['media_assets'] ?? [], ['checksum'], false, false)) {
            $missing[] = 'media_assets.index.checksum';
        }

        return array_values(array_unique($missing));
    }

    /**
     * @param  array<string, list<string>|array<string, array<string, mixed>>>  $columns
     * @param  array<string, array<string, array{unique:bool,columns:list<string>}>>  $indexes
     * @param  array<string, array<string, array{columns:list<string>,referenced_table:string,referenced_columns:list<string>,on_delete:string}>>  $foreignKeys
     * @param  array<string, array<string, string>>  $checks
     * @param  array<string, array{engine:string,collation:string}>  $tableMetadata
     * @return list<string>
     */
    public static function missingForExistingTables(array $tables, array $columns, array $indexes = [], array $foreignKeys = [], array $checks = [], array $tableMetadata = []): array
    {
        $missing = [];
        foreach (self::versions() as $versionNumber => $version) {
            if ($versionNumber > 3) {
                continue;
            }
            foreach ($version as $table => $requiredColumns) {
                if (in_array($table, $tables, true)) {
                    $missing = array_merge($missing, self::validateTable($table, $requiredColumns, $columns, $indexes, $foreignKeys, $checks, $tableMetadata));
                }
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * @param  list<string>  $requiredColumns
     * @param  array<string, list<string>|array<string, array<string, mixed>>>  $columns
     * @param  array<string, array<string, array{unique:bool,columns:list<string>}>>  $indexes
     * @param  array<string, array<string, array{columns:list<string>,referenced_table:string,referenced_columns:list<string>,on_delete:string}>>  $foreignKeys
     * @param  array<string, array<string, string>>  $checks
     * @param  array<string, array{engine:string,collation:string}>  $tableMetadata
     * @return list<string>
     */
    private static function validateTable(string $table, array $requiredColumns, array $columns, array $indexes, array $foreignKeys, array $checks, array $tableMetadata): array
    {
        $missing = [];
        $contract = self::contracts()[$table] ?? null;
        foreach ($requiredColumns as $column) {
            $actual = self::column($columns, $table, $column);
            if ($actual === null) {
                $missing[] = $table.'.'.$column;

                continue;
            }
            $expected = $contract['columns'][$column] ?? null;
            if (is_array($expected) && is_array($actual) && ! ($actual['legacy'] ?? false)) {
                if (strtolower((string) ($actual['type'] ?? '')) !== strtolower((string) ($expected['type'] ?? ''))) {
                    $missing[] = $table.'.'.$column.'.type';
                }
                if (strtoupper((string) ($actual['nullable'] ?? '')) !== strtoupper((string) ($expected['nullable'] ?? ''))) {
                    $missing[] = $table.'.'.$column.'.nullable';
                }
                if (($expected['check_default'] ?? false) && ! self::sameDefault($actual['default'] ?? null, $expected['default'] ?? null)) {
                    $missing[] = $table.'.'.$column.'.default';
                }
                if (($expected['auto_increment'] ?? false) && ! str_contains(strtoupper((string) ($actual['extra'] ?? '')), 'AUTO_INCREMENT')) {
                    $missing[] = $table.'.'.$column.'.auto_increment';
                }
            }
        }
        if ($contract === null) {
            return $missing;
        }

        $metadata = $tableMetadata[$table] ?? null;
        if (is_array($metadata)) {
            if (strtoupper((string) ($metadata['engine'] ?? '')) !== 'INNODB') {
                $missing[] = $table.'.engine';
            }
            if (! str_starts_with(strtolower((string) ($metadata['collation'] ?? '')), 'utf8mb4_')) {
                $missing[] = $table.'.collation';
            }
        }
        foreach ($contract['primary'] as $primaryColumns) {
            if (! self::hasIndex($indexes[$table] ?? [], $primaryColumns, true, true)) {
                $missing[] = $table.'.primary_key';
            }
        }
        foreach ($contract['unique'] as [$label, $uniqueColumns]) {
            if (! self::hasIndex($indexes[$table] ?? [], $uniqueColumns, true, false)) {
                $missing[] = $table.'.unique.'.strtolower((string) $label);
            }
        }
        foreach (self::indexes()[$table] ?? [] as [$label, $indexColumns]) {
            if (! self::hasIndex($indexes[$table] ?? [], $indexColumns, false, false)) {
                $missing[] = $table.'.index.'.strtolower((string) $label);
            }
        }
        foreach ($contract['foreign'] as [$label, $sourceColumns, $referencedTable, $referencedColumns, $onDelete]) {
            if (! self::hasForeignKey($foreignKeys[$table] ?? [], $sourceColumns, $referencedTable, $referencedColumns, $onDelete)) {
                $missing[] = $table.'.foreign.'.strtolower((string) $label);
            }
        }
        foreach ($contract['checks'] as [$label, $expression]) {
            if (! self::hasCheck($checks[$table] ?? [], $expression)) {
                $missing[] = $table.'.check.'.strtolower((string) $label);
            }
        }

        return $missing;
    }

    /** @param array<string, list<string>|array<string, array<string, mixed>>> $columns */
    private static function column(array $columns, string $table, string $column): ?array
    {
        $tableColumns = $columns[$table] ?? [];
        if (array_is_list($tableColumns)) {
            return in_array($column, $tableColumns, true) ? ['legacy' => true] : null;
        }

        return isset($tableColumns[$column]) && is_array($tableColumns[$column]) ? $tableColumns[$column] : null;
    }

    /** @param array<string, array{unique:bool,columns:list<string>}> $indexes */
    private static function hasIndex(array $indexes, array $columns, bool $unique, bool $primary): bool
    {
        foreach ($indexes as $name => $index) {
            if ($primary && strtoupper($name) !== 'PRIMARY') {
                continue;
            }
            if ((bool) ($index['unique'] ?? false) !== $unique || ($index['columns'] ?? []) !== $columns) {
                continue;
            }

            return true;
        }

        return false;
    }

    /** @param array<string, array{columns:list<string>,referenced_table:string,referenced_columns:list<string>,on_delete:string}> $foreignKeys */
    private static function hasForeignKey(array $foreignKeys, array $columns, string $referencedTable, array $referencedColumns, string $onDelete): bool
    {
        foreach ($foreignKeys as $foreignKey) {
            if (($foreignKey['columns'] ?? []) === $columns
                && strtolower((string) ($foreignKey['referenced_table'] ?? '')) === strtolower($referencedTable)
                && ($foreignKey['referenced_columns'] ?? []) === $referencedColumns
                && strtoupper((string) ($foreignKey['on_delete'] ?? '')) === strtoupper($onDelete)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, string> $checks */
    private static function hasCheck(array $checks, string $expected): bool
    {
        $expected = self::normalizeCheck($expected);
        foreach ($checks as $check) {
            if (self::normalizeCheck($check) === $expected) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeCheck(string $check): string
    {
        return strtolower(preg_replace('/[`\s()]+/', '', $check) ?? $check);
    }

    private static function sameDefault(mixed $actual, mixed $expected): bool
    {
        $normalize = static function (mixed $value): string {
            $value = trim((string) $value, "'\" ");
            $value = preg_replace('/\(\)$/', '', strtoupper($value)) ?? $value;

            return $value;
        };

        return $normalize($actual) === $normalize($expected);
    }

    /** @return array<string, array<string, mixed>> */
    private static function contracts(): array
    {
        static $contracts;
        if (is_array($contracts)) {
            return $contracts;
        }

        $contracts = [
            'users' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'name' => self::c('varchar(255)'), 'email' => self::c('varchar(255)'), 'email_verified_at' => self::c('timestamp', true), 'password' => self::c('varchar(255)'), 'remember_token' => self::c('varchar(100)', true), 'status' => self::c('varchar(20)', false, 'active'), 'access_expires_at' => self::c('timestamp', true), 'last_login_at' => self::c('timestamp', true), 'last_login_ip' => self::c('varchar(45)', true), 'failed_login_count' => self::c('int unsigned', false, '0'), 'suspended_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['users_email_unique', ['email']]]),
            'roles' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'name' => self::c('varchar(255)'), 'slug' => self::c('varchar(255)'), 'subject_type' => self::c('varchar(20)', false, 'human'), 'description' => self::c('text', true), 'is_system' => self::c('tinyint(1)', false, '0'), 'is_owner_role' => self::c('tinyint(1)', false, '0'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['roles_slug_unique', ['slug']]]),
            'permissions' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'slug' => self::c('varchar(255)'), 'domain' => self::c('varchar(50)'), 'action' => self::c('varchar(50)'), 'description' => self::c('text', true), 'is_owner_only' => self::c('tinyint(1)', false, '0'), 'is_future' => self::c('tinyint(1)', false, '0'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['permissions_slug_unique', ['slug']]]),
            'agents' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'identifier' => self::c('varchar(255)'), 'name' => self::c('varchar(255)'), 'description' => self::c('text', true), 'provider' => self::c('varchar(255)', true), 'responsible_user_id' => self::c('bigint unsigned', true), 'status' => self::c('varchar(20)', false, 'active'), 'access_expires_at' => self::c('timestamp', true), 'rate_limit_per_minute' => self::c('int unsigned', false, '60'), 'operation_limit' => self::c('int unsigned', true), 'operation_window_seconds' => self::c('int unsigned', true), 'allowed_ips' => self::c('json', true), 'last_used_at' => self::c('timestamp', true), 'suspended_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['agents_identifier_unique', ['identifier']]], [['agents_responsible_user_id_foreign', ['responsible_user_id'], 'users', ['id'], 'SET NULL']]),
            'role_permissions' => self::table(['role_id' => self::c('bigint unsigned'), 'permission_id' => self::c('bigint unsigned'), 'effect' => self::c('varchar(10)', false, 'allow'), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true)], [], [['role_permissions_role_id_foreign', ['role_id'], 'roles', ['id'], 'CASCADE'], ['role_permissions_permission_id_foreign', ['permission_id'], 'permissions', ['id'], 'CASCADE']], ['role_id', 'permission_id']),
            'role_user' => self::table(['user_id' => self::c('bigint unsigned'), 'role_id' => self::c('bigint unsigned'), 'effect' => self::c('varchar(10)', false, 'allow'), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true)], [], [['role_user_user_id_foreign', ['user_id'], 'users', ['id'], 'CASCADE'], ['role_user_role_id_foreign', ['role_id'], 'roles', ['id'], 'CASCADE']], ['user_id', 'role_id']),
            'role_agent' => self::table(['agent_id' => self::c('bigint unsigned'), 'role_id' => self::c('bigint unsigned'), 'effect' => self::c('varchar(10)', false, 'allow'), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true)], [], [['role_agent_agent_id_foreign', ['agent_id'], 'agents', ['id'], 'CASCADE'], ['role_agent_role_id_foreign', ['role_id'], 'roles', ['id'], 'CASCADE']], ['agent_id', 'role_id']),
            'user_permissions' => self::table(['user_id' => self::c('bigint unsigned'), 'permission_id' => self::c('bigint unsigned'), 'effect' => self::c('varchar(10)', false, 'allow'), 'scope_json' => self::c('json', true), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['user_permissions_user_id_foreign', ['user_id'], 'users', ['id'], 'CASCADE'], ['user_permissions_permission_id_foreign', ['permission_id'], 'permissions', ['id'], 'CASCADE']], ['user_id', 'permission_id']),
            'agent_permissions' => self::table(['agent_id' => self::c('bigint unsigned'), 'permission_id' => self::c('bigint unsigned'), 'effect' => self::c('varchar(10)', false, 'allow'), 'scope_json' => self::c('json', true), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['agent_permissions_agent_id_foreign', ['agent_id'], 'agents', ['id'], 'CASCADE'], ['agent_permissions_permission_id_foreign', ['permission_id'], 'permissions', ['id'], 'CASCADE']], ['agent_id', 'permission_id']),
            'site_owners' => self::table(['id' => self::c('tinyint unsigned'), 'user_id' => self::c('bigint unsigned'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['site_owners_user_id_unique', ['user_id']]], [['site_owners_user_id_foreign', ['user_id'], 'users', ['id'], 'RESTRICT']], ['id'], [['site_owners_id_singleton', 'id = 1']]),
            'api_tokens' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'tokenable_type' => self::c('varchar(30)'), 'tokenable_id' => self::c('bigint unsigned'), 'name' => self::c('varchar(255)'), 'token_hash' => self::c('char(64)'), 'abilities' => self::c('json'), 'resource_scopes' => self::c('json', true), 'rate_limit_per_minute' => self::c('int unsigned', true), 'operation_limit' => self::c('int unsigned', true), 'operation_window_seconds' => self::c('int unsigned', true), 'allowed_ips' => self::c('json', true), 'last_used_at' => self::c('timestamp', true), 'last_used_ip' => self::c('varchar(45)', true), 'expires_at' => self::c('timestamp', true), 'revoked_at' => self::c('timestamp', true), 'created_by_user_id' => self::c('bigint unsigned', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['api_tokens_token_hash_unique', ['token_hash']]], [['api_tokens_created_by_user_id_foreign', ['created_by_user_id'], 'users', ['id'], 'SET NULL']]),
            'access_scopes' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'subject_type' => self::c('varchar(30)'), 'subject_id' => self::c('bigint unsigned'), 'api_token_id' => self::c('bigint unsigned', true), 'resource_type' => self::c('varchar(100)'), 'resource_id' => self::c('varchar(255)', true), 'actions' => self::c('json'), 'starts_at' => self::c('timestamp', true), 'ends_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['access_scopes_api_token_id_foreign', ['api_token_id'], 'api_tokens', ['id'], 'CASCADE']]),
            'two_factor_authentications' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'user_id' => self::c('bigint unsigned'), 'secret' => self::c('text'), 'recovery_codes' => self::c('text'), 'enabled_at' => self::c('timestamp', true), 'confirmed_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['two_factor_authentications_user_id_unique', ['user_id']]], [['two_factor_authentications_user_id_foreign', ['user_id'], 'users', ['id'], 'CASCADE']]),
            'password_reset_tokens' => self::table(['email' => self::c('varchar(255)'), 'token' => self::c('varchar(255)'), 'created_at' => self::c('timestamp', true)], [], [], ['email']),
            'sessions' => self::table(['id' => self::c('varchar(255)'), 'user_id' => self::c('bigint unsigned', true), 'ip_address' => self::c('varchar(45)', true), 'user_agent' => self::c('text', true), 'payload' => self::c('longtext'), 'last_activity' => self::c('int')]),
            'security_events' => self::table(['id' => self::c('char(36)'), 'actor_type' => self::c('varchar(30)', true), 'actor_id' => self::c('bigint unsigned', true), 'event' => self::c('varchar(100)'), 'subject_type' => self::c('varchar(100)', true), 'subject_id' => self::c('varchar(255)', true), 'request_id' => self::c('char(36)', true), 'ip_address' => self::c('varchar(45)', true), 'user_agent' => self::c('text', true), 'success' => self::c('tinyint(1)', false, '1'), 'metadata' => self::c('json', true), 'created_at' => self::c('timestamp', false, 'CURRENT_TIMESTAMP')]),
            'audit_logs' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'actor_type' => self::c('varchar(30)', true), 'actor_id' => self::c('bigint unsigned', true), 'action' => self::c('varchar(100)'), 'target_type' => self::c('varchar(100)', true), 'target_id' => self::c('varchar(255)', true), 'request_id' => self::c('char(36)', true), 'metadata' => self::c('json', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)]),
            'settings' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'namespace' => self::c('varchar(100)'), 'key' => self::c('varchar(190)'), 'type' => self::c('varchar(30)'), 'value' => self::c('longtext', true), 'default_value' => self::c('longtext', true), 'validation_rules' => self::c('json', true), 'description' => self::c('text', true), 'is_public' => self::c('tinyint(1)', false, '1'), 'is_sensitive' => self::c('tinyint(1)', false, '0'), 'is_protected' => self::c('tinyint(1)', false, '0'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['settings_namespace_key_unique', ['namespace', 'key']]]),
            'setting_changes' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'setting_id' => self::c('bigint unsigned', true), 'namespace' => self::c('varchar(100)'), 'key' => self::c('varchar(190)'), 'actor_type' => self::c('varchar(30)', true), 'actor_id' => self::c('bigint unsigned', true), 'action' => self::c('varchar(50)'), 'old_value_hash' => self::c('char(64)', true), 'new_value_hash' => self::c('char(64)', true), 'old_value_present' => self::c('tinyint(1)', false, '0'), 'new_value_present' => self::c('tinyint(1)', false, '0'), 'metadata' => self::c('json', true), 'created_at' => self::c('timestamp', false, 'CURRENT_TIMESTAMP')], [], [['setting_changes_setting_foreign', ['setting_id'], 'settings', ['id'], 'SET NULL']]),
            'modules' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'slug' => self::c('varchar(100)'), 'name' => self::c('varchar(150)'), 'version' => self::c('varchar(50)'), 'description' => self::c('text', true), 'service_provider' => self::c('varchar(255)', true), 'status' => self::c('varchar(20)', false, 'enabled'), 'config' => self::c('json', true), 'is_core' => self::c('tinyint(1)', false, '0'), 'installed_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'dependencies' => self::c('json', true), 'minimum_core_version' => self::c('varchar(50)', true), 'permissions' => self::c('json', true), 'settings' => self::c('json', true), 'services' => self::c('json', true), 'events' => self::c('json', true), 'health_status' => self::c('varchar(20)', false, 'unknown'), 'health_details' => self::c('json', true)], [['modules_slug_unique', ['slug']]]),
            'categories' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'name' => self::c('varchar(150)'), 'slug' => self::c('varchar(190)'), 'description' => self::c('text', true), 'meta_title' => self::c('varchar(255)', true), 'meta_description' => self::c('text', true), 'canonical_url' => self::c('varchar(2048)', true), 'meta_robots' => self::c('varchar(24)', true), 'og_title' => self::c('varchar(255)', true), 'og_description' => self::c('text', true), 'og_image_url' => self::c('varchar(2048)', true), 'parent_id' => self::c('bigint unsigned', true), 'lock_version' => self::c('int unsigned', false, '1'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'deleted_at' => self::c('timestamp', true)], [['categories_slug_unique', ['slug']]], [['categories_parent_foreign', ['parent_id'], 'categories', ['id'], 'SET NULL']]),
            'tags' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'name' => self::c('varchar(150)'), 'slug' => self::c('varchar(190)'), 'description' => self::c('text', true), 'meta_title' => self::c('varchar(255)', true), 'meta_description' => self::c('text', true), 'canonical_url' => self::c('varchar(2048)', true), 'meta_robots' => self::c('varchar(24)', true), 'og_title' => self::c('varchar(255)', true), 'og_description' => self::c('text', true), 'og_image_url' => self::c('varchar(2048)', true), 'lock_version' => self::c('int unsigned', false, '1'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'deleted_at' => self::c('timestamp', true)], [['tags_slug_unique', ['slug']]]),
            'posts' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'title' => self::c('varchar(255)'), 'slug' => self::c('varchar(190)'), 'excerpt' => self::c('text', true), 'body' => self::c('longtext'), 'body_format' => self::c('varchar(20)', false, 'html'), 'author_type' => self::c('varchar(100)'), 'author_id' => self::c('bigint unsigned'), 'status' => self::c('varchar(30)', false, 'draft'), 'published_snapshot' => self::c('json', true), 'featured_media_reference' => self::c('varchar(255)', true), 'meta_title' => self::c('varchar(255)', true), 'meta_description' => self::c('text', true), 'canonical_url' => self::c('varchar(2048)', true), 'meta_robots' => self::c('varchar(24)', true), 'og_title' => self::c('varchar(255)', true), 'og_description' => self::c('text', true), 'og_image_url' => self::c('varchar(2048)', true), 'comments_enabled' => self::c('tinyint(1)', false, '1'), 'is_featured' => self::c('tinyint(1)', false, '0'), 'published_at' => self::c('timestamp', true), 'scheduled_at' => self::c('timestamp', true), 'lock_version' => self::c('int unsigned', false, '1'), 'revision_version' => self::c('int unsigned', false, '0'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'deleted_at' => self::c('timestamp', true)], [['posts_slug_unique', ['slug']]]),
            'pages' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'title' => self::c('varchar(255)'), 'slug' => self::c('varchar(190)'), 'body' => self::c('longtext'), 'body_format' => self::c('varchar(20)', false, 'html'), 'author_type' => self::c('varchar(100)'), 'author_id' => self::c('bigint unsigned'), 'status' => self::c('varchar(30)', false, 'draft'), 'published_snapshot' => self::c('json', true), 'featured_media_reference' => self::c('varchar(255)', true), 'meta_title' => self::c('varchar(255)', true), 'meta_description' => self::c('text', true), 'canonical_url' => self::c('varchar(2048)', true), 'meta_robots' => self::c('varchar(24)', true), 'og_title' => self::c('varchar(255)', true), 'og_description' => self::c('text', true), 'og_image_url' => self::c('varchar(2048)', true), 'is_homepage' => self::c('tinyint(1)', false, '0'), 'show_in_navigation' => self::c('tinyint(1)', false, '1'), 'sort_order' => self::c('int unsigned', false, '0'), 'parent_id' => self::c('bigint unsigned', true), 'published_at' => self::c('timestamp', true), 'scheduled_at' => self::c('timestamp', true), 'lock_version' => self::c('int unsigned', false, '1'), 'revision_version' => self::c('int unsigned', false, '0'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'deleted_at' => self::c('timestamp', true)], [['pages_slug_unique', ['slug']]], [['pages_parent_foreign', ['parent_id'], 'pages', ['id'], 'SET NULL']]),
            'media_assets' => self::table(['id' => self::c('char(36)'), 'owner_type' => self::c('varchar(30)'), 'owner_id' => self::c('bigint unsigned'), 'checksum' => self::c('varchar(64)'), 'original_name' => self::c('varchar(255)'), 'mime_type' => self::c('varchar(100)'), 'size' => self::c('bigint unsigned'), 'optimized_size' => self::c('bigint unsigned', true), 'width' => self::c('int unsigned', true), 'height' => self::c('int unsigned', true), 'storage_path' => self::c('varchar(500)'), 'original_path' => self::c('varchar(500)'), 'thumbnail_path' => self::c('varchar(500)', true), 'title' => self::c('varchar(255)', true), 'description' => self::c('text', true), 'alt_text' => self::c('varchar(500)', true), 'category' => self::c('varchar(100)', true), 'visibility' => self::c('varchar(10)', false, 'public'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['media_owner_checksum_unique', ['owner_type', 'owner_id', 'checksum']]]),
            'media_usages' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'media_id' => self::c('char(36)'), 'resource_type' => self::c('varchar(50)'), 'resource_id' => self::c('varchar(100)'), 'field' => self::c('varchar(100)'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['media_usage_resource_unique', ['media_id', 'resource_type', 'resource_id', 'field']]], [['media_usages_media_id_foreign', ['media_id'], 'media_assets', ['id'], 'CASCADE']]),
            'galleries' => self::table(['id' => self::c('char(36)'), 'title' => self::c('varchar(255)'), 'description' => self::c('text', true), 'featured_media_id' => self::c('char(36)', true), 'display_mode' => self::c('varchar(12)', false, 'grid'), 'columns' => self::c('tinyint unsigned', false, '3'), 'lightbox' => self::c('tinyint(1)', false, '1'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['galleries_featured_media_id_foreign', ['featured_media_id'], 'media_assets', ['id'], 'SET NULL']]),
            'gallery_items' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'gallery_id' => self::c('char(36)'), 'media_id' => self::c('char(36)'), 'position' => self::c('int unsigned', false, '0'), 'title' => self::c('varchar(255)', true), 'description' => self::c('text', true), 'alt_text' => self::c('varchar(500)', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['gallery_items_gallery_id_media_id_unique', ['gallery_id', 'media_id']], ['gallery_items_gallery_id_position_unique', ['gallery_id', 'position']]], [['gallery_items_gallery_id_foreign', ['gallery_id'], 'galleries', ['id'], 'CASCADE'], ['gallery_items_media_id_foreign', ['media_id'], 'media_assets', ['id'], 'RESTRICT']]),
            'gallery_usages' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'gallery_id' => self::c('char(36)'), 'resource_type' => self::c('varchar(40)'), 'resource_id' => self::c('varchar(100)'), 'field' => self::c('varchar(80)'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['gallery_usages_gallery_id_resource_type_resource_id_field_unique', ['gallery_id', 'resource_type', 'resource_id', 'field']]], [['gallery_usages_gallery_id_foreign', ['gallery_id'], 'galleries', ['id'], 'RESTRICT']]),
            'content_slug_redirects' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'content_type' => self::c('varchar(16)'), 'content_id' => self::c('bigint unsigned'), 'old_slug' => self::c('varchar(190)'), 'target_slug' => self::c('varchar(190)'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['content_slug_redirect_type_old_unique', ['content_type', 'old_slug']]]),
            'category_post' => self::table(['post_id' => self::c('bigint unsigned'), 'category_id' => self::c('bigint unsigned')], [], [['category_post_post_foreign', ['post_id'], 'posts', ['id'], 'CASCADE'], ['category_post_category_foreign', ['category_id'], 'categories', ['id'], 'CASCADE']], ['post_id', 'category_id']),
            'post_tag' => self::table(['post_id' => self::c('bigint unsigned'), 'tag_id' => self::c('bigint unsigned')], [], [['post_tag_post_foreign', ['post_id'], 'posts', ['id'], 'CASCADE'], ['post_tag_tag_foreign', ['tag_id'], 'tags', ['id'], 'CASCADE']], ['post_id', 'tag_id']),
            'content_revisions' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'revisionable_type' => self::c('varchar(100)'), 'revisionable_id' => self::c('bigint unsigned'), 'version' => self::c('int unsigned'), 'snapshot' => self::c('json'), 'change_summary' => self::c('text', true), 'editor_type' => self::c('varchar(100)'), 'editor_id' => self::c('bigint unsigned'), 'created_at' => self::c('timestamp', false, 'CURRENT_TIMESTAMP')], [['content_revisions_version_unique', ['revisionable_type', 'revisionable_id', 'version']]]),
            'idempotency_keys' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'key' => self::c('varchar(100)'), 'actor_type' => self::c('varchar(100)'), 'actor_id' => self::c('bigint unsigned'), 'operation' => self::c('varchar(120)'), 'request_hash' => self::c('char(64)'), 'response_body' => self::c('json'), 'status_code' => self::c('smallint unsigned', false, '200'), 'expires_at' => self::c('timestamp'), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [['idempotency_actor_operation_unique', ['key', 'actor_type', 'actor_id', 'operation']]]),
            'comments' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'content_type' => self::c('varchar(30)'), 'content_id' => self::c('bigint unsigned'), 'parent_id' => self::c('bigint unsigned', true), 'author_type' => self::c('varchar(30)', true), 'author_id' => self::c('bigint unsigned', true), 'guest_name' => self::c('varchar(150)', true), 'guest_email' => self::c('varchar(255)', true), 'body' => self::c('text'), 'status' => self::c('varchar(20)', false, 'pending'), 'report_count' => self::c('int unsigned', false, '0'), 'moderated_at' => self::c('timestamp', true), 'moderated_by_type' => self::c('varchar(30)', true), 'moderated_by_id' => self::c('bigint unsigned', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true), 'deleted_at' => self::c('timestamp', true)], [], [['comments_parent_foreign', ['parent_id'], 'comments', ['id'], 'SET NULL']]),
            'comment_reports' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'comment_id' => self::c('bigint unsigned'), 'reporter_type' => self::c('varchar(30)', true), 'reporter_id' => self::c('bigint unsigned', true), 'reason' => self::c('varchar(500)'), 'source_hash' => self::c('char(64)', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['comment_reports_comment_foreign', ['comment_id'], 'comments', ['id'], 'CASCADE']]),
            'messages' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'sender_name' => self::c('varchar(150)'), 'sender_email' => self::c('varchar(255)'), 'subject' => self::c('varchar(255)'), 'body' => self::c('text'), 'status' => self::c('varchar(20)', false, 'unread'), 'assigned_type' => self::c('varchar(30)', true), 'assigned_id' => self::c('bigint unsigned', true), 'source_ip_hash' => self::c('char(64)', true), 'replied_at' => self::c('timestamp', true), 'archived_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)]),
            'message_replies' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'message_id' => self::c('bigint unsigned'), 'author_type' => self::c('varchar(30)'), 'author_id' => self::c('bigint unsigned'), 'body' => self::c('text'), 'delivery_status' => self::c('varchar(20)', false, 'internal'), 'sent_at' => self::c('timestamp', true), 'created_at' => self::c('timestamp', true), 'updated_at' => self::c('timestamp', true)], [], [['message_replies_message_foreign', ['message_id'], 'messages', ['id'], 'CASCADE']]),
            'message_events' => self::table(['id' => self::c('bigint unsigned', false, self::NO_DEFAULT, true), 'message_id' => self::c('bigint unsigned'), 'actor_type' => self::c('varchar(30)', true), 'actor_id' => self::c('bigint unsigned', true), 'action' => self::c('varchar(50)'), 'metadata' => self::c('json', true), 'created_at' => self::c('timestamp', false, 'CURRENT_TIMESTAMP')], [], [['message_events_message_foreign', ['message_id'], 'messages', ['id'], 'CASCADE']]),
        ];

        return $contracts;
    }

    /** @return array<string, list<array{0:string,1:list<string>}>> */
    private static function indexes(): array
    {
        return [
            'users' => [['users_status_access_expires_at_index', ['status', 'access_expires_at']]],
            'roles' => [['roles_subject_type_is_system_index', ['subject_type', 'is_system']]],
            'permissions' => [['permissions_domain_action_index', ['domain', 'action']]],
            'agents' => [['agents_status_access_expires_at_index', ['status', 'access_expires_at']]],
            'role_permissions' => [['role_permissions_effect_window_index', ['effect', 'starts_at', 'ends_at']]],
            'role_user' => [['role_user_effect_window_index', ['effect', 'starts_at', 'ends_at']]],
            'role_agent' => [['role_agent_effect_window_index', ['effect', 'starts_at', 'ends_at']]],
            'user_permissions' => [['user_permissions_effect_window_index', ['effect', 'starts_at', 'ends_at']]],
            'agent_permissions' => [['agent_permissions_effect_window_index', ['effect', 'starts_at', 'ends_at']]],
            'api_tokens' => [['api_tokens_tokenable_index', ['tokenable_type', 'tokenable_id']], ['api_tokens_revoked_expires_index', ['revoked_at', 'expires_at']]],
            'access_scopes' => [['access_scopes_subject_index', ['subject_type', 'subject_id']], ['access_scopes_resource_index', ['resource_type', 'resource_id']], ['access_scopes_window_index', ['starts_at', 'ends_at']]],
            'security_events' => [['security_events_actor_index', ['actor_type', 'actor_id']], ['security_events_event_created_index', ['event', 'created_at']], ['security_events_request_id_index', ['request_id']]],
            'audit_logs' => [['audit_logs_actor_index', ['actor_type', 'actor_id']], ['audit_logs_target_index', ['target_type', 'target_id']], ['audit_logs_action_created_index', ['action', 'created_at']]],
            'settings' => [['settings_namespace_public_index', ['namespace', 'is_public']]],
            'setting_changes' => [['setting_changes_setting_foreign', ['setting_id']], ['setting_changes_namespace_key_created_index', ['namespace', 'key', 'created_at']], ['setting_changes_actor_index', ['actor_type', 'actor_id']]],
            'modules' => [['modules_status_core_index', ['status', 'is_core']]],
            'categories' => [['categories_parent_deleted_index', ['parent_id', 'deleted_at']]],
            'posts' => [['posts_status_publication_index', ['status', 'published_at', 'scheduled_at']], ['posts_author_index', ['author_type', 'author_id']]],
            'pages' => [['pages_status_publication_index', ['status', 'published_at', 'scheduled_at']], ['pages_author_index', ['author_type', 'author_id']], ['pages_parent_index', ['parent_id']]],
            'content_revisions' => [['content_revisions_revisionable_index', ['revisionable_type', 'revisionable_id']], ['content_revisions_editor_index', ['editor_type', 'editor_id']]],
            'idempotency_keys' => [['idempotency_keys_expires_index', ['expires_at']]],
            'content_slug_redirects' => [['content_slug_redirect_content_index', ['content_type', 'content_id']]],
            'media_assets' => [['media_category_created_index', ['category', 'created_at']], ['media_mime_created_index', ['mime_type', 'created_at']]],
            'media_usages' => [['media_usage_resource_index', ['resource_type', 'resource_id']]],
            'galleries' => [['galleries_updated_at_index', ['updated_at']]],
            'comments' => [['comments_content_status_index', ['content_type', 'content_id', 'status']], ['comments_author_index', ['author_type', 'author_id']], ['comments_status_created_index', ['status', 'created_at']]],
            'comment_reports' => [['comment_reports_reporter_index', ['reporter_type', 'reporter_id']]],
            'messages' => [['messages_status_created_index', ['status', 'created_at']], ['messages_assigned_index', ['assigned_type', 'assigned_id']]],
            'message_replies' => [['message_replies_author_index', ['author_type', 'author_id']]],
            'message_events' => [['message_events_actor_index', ['actor_type', 'actor_id']], ['message_events_message_created_index', ['message_id', 'created_at']]],
        ];
    }

    /** @param array<string, array<string, mixed>> $columns */
    /** @param list<array{0:string,1:list<string>}> $unique */
    /** @param list<array{0:string,1:list<string>,2:string,3:list<string>,4:string}> $foreign */
    /** @param list<string> $primary */
    /** @param list<array{0:string,1:string}> $checks */
    private static function table(array $columns, array $unique = [], array $foreign = [], array $primary = ['id'], array $checks = []): array
    {
        return [
            'columns' => $columns,
            'primary' => [$primary],
            'unique' => $unique,
            'foreign' => $foreign,
            'checks' => $checks,
        ];
    }

    private static function c(string $type, bool $nullable = false, mixed $default = self::NO_DEFAULT, bool $autoIncrement = false): array
    {
        return [
            'type' => $type,
            'nullable' => $nullable ? 'YES' : 'NO',
            'default' => $default,
            'check_default' => $default !== self::NO_DEFAULT,
            'auto_increment' => $autoIncrement,
        ];
    }
}
