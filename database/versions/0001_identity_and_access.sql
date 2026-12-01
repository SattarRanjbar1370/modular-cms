-- Modular CMS schema version 0001: identity and access control.
-- Target: MySQL 8.0+ / MariaDB compatible mode with InnoDB and utf8mb4.
-- No owner, user password, token or other credential is created here.

CREATE TABLE IF NOT EXISTS `users` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL,
    `email` varchar(255) NOT NULL,
    `email_verified_at` timestamp NULL,
    `password` varchar(255) NOT NULL,
    `remember_token` varchar(100) NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `access_expires_at` timestamp NULL,
    `last_login_at` timestamp NULL,
    `last_login_ip` varchar(45) NULL,
    `failed_login_count` int unsigned NOT NULL DEFAULT 0,
    `suspended_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `users_email_unique` (`email`),
    KEY `users_status_access_expires_at_index` (`status`, `access_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roles` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL,
    `slug` varchar(255) NOT NULL,
    `subject_type` varchar(20) NOT NULL DEFAULT 'human',
    `description` text NULL,
    `is_system` tinyint(1) NOT NULL DEFAULT 0,
    `is_owner_role` tinyint(1) NOT NULL DEFAULT 0,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `roles_slug_unique` (`slug`),
    KEY `roles_subject_type_is_system_index` (`subject_type`, `is_system`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `slug` varchar(255) NOT NULL,
    `domain` varchar(50) NOT NULL,
    `action` varchar(50) NOT NULL,
    `description` text NULL,
    `is_owner_only` tinyint(1) NOT NULL DEFAULT 0,
    `is_future` tinyint(1) NOT NULL DEFAULT 0,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `permissions_slug_unique` (`slug`),
    KEY `permissions_domain_action_index` (`domain`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agents` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `identifier` varchar(255) NOT NULL,
    `name` varchar(255) NOT NULL,
    `description` text NULL,
    `provider` varchar(255) NULL,
    `responsible_user_id` bigint unsigned NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `access_expires_at` timestamp NULL,
    `rate_limit_per_minute` int unsigned NOT NULL DEFAULT 60,
    `operation_limit` int unsigned NULL,
    `operation_window_seconds` int unsigned NULL,
    `allowed_ips` json NULL,
    `last_used_at` timestamp NULL,
    `suspended_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `agents_identifier_unique` (`identifier`),
    KEY `agents_status_access_expires_at_index` (`status`, `access_expires_at`),
    CONSTRAINT `agents_responsible_user_id_foreign` FOREIGN KEY (`responsible_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id` bigint unsigned NOT NULL,
    `permission_id` bigint unsigned NOT NULL,
    `effect` varchar(10) NOT NULL DEFAULT 'allow',
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    KEY `role_permissions_effect_window_index` (`effect`, `starts_at`, `ends_at`),
    CONSTRAINT `role_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
    CONSTRAINT `role_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_user` (
    `user_id` bigint unsigned NOT NULL,
    `role_id` bigint unsigned NOT NULL,
    `effect` varchar(10) NOT NULL DEFAULT 'allow',
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    PRIMARY KEY (`user_id`, `role_id`),
    KEY `role_user_effect_window_index` (`effect`, `starts_at`, `ends_at`),
    CONSTRAINT `role_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `role_user_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_agent` (
    `agent_id` bigint unsigned NOT NULL,
    `role_id` bigint unsigned NOT NULL,
    `effect` varchar(10) NOT NULL DEFAULT 'allow',
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    PRIMARY KEY (`agent_id`, `role_id`),
    KEY `role_agent_effect_window_index` (`effect`, `starts_at`, `ends_at`),
    CONSTRAINT `role_agent_agent_id_foreign` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `role_agent_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_permissions` (
    `user_id` bigint unsigned NOT NULL,
    `permission_id` bigint unsigned NOT NULL,
    `effect` varchar(10) NOT NULL DEFAULT 'allow',
    `scope_json` json NULL,
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`user_id`, `permission_id`),
    KEY `user_permissions_effect_window_index` (`effect`, `starts_at`, `ends_at`),
    CONSTRAINT `user_permissions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `user_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_permissions` (
    `agent_id` bigint unsigned NOT NULL,
    `permission_id` bigint unsigned NOT NULL,
    `effect` varchar(10) NOT NULL DEFAULT 'allow',
    `scope_json` json NULL,
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`agent_id`, `permission_id`),
    KEY `agent_permissions_effect_window_index` (`effect`, `starts_at`, `ends_at`),
    CONSTRAINT `agent_permissions_agent_id_foreign` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `agent_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_owners` (
    `id` tinyint unsigned NOT NULL,
    `user_id` bigint unsigned NOT NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `site_owners_user_id_unique` (`user_id`),
    CONSTRAINT `site_owners_id_singleton` CHECK (`id` = 1),
    CONSTRAINT `site_owners_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_tokens` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `tokenable_type` varchar(30) NOT NULL,
    `tokenable_id` bigint unsigned NOT NULL,
    `name` varchar(255) NOT NULL,
    `token_hash` char(64) NOT NULL,
    `abilities` json NOT NULL,
    `resource_scopes` json NULL,
    `rate_limit_per_minute` int unsigned NULL,
    `operation_limit` int unsigned NULL,
    `operation_window_seconds` int unsigned NULL,
    `allowed_ips` json NULL,
    `last_used_at` timestamp NULL,
    `last_used_ip` varchar(45) NULL,
    `expires_at` timestamp NULL,
    `revoked_at` timestamp NULL,
    `created_by_user_id` bigint unsigned NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `api_tokens_token_hash_unique` (`token_hash`),
    KEY `api_tokens_tokenable_index` (`tokenable_type`, `tokenable_id`),
    KEY `api_tokens_revoked_expires_index` (`revoked_at`, `expires_at`),
    CONSTRAINT `api_tokens_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `access_scopes` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `subject_type` varchar(30) NOT NULL,
    `subject_id` bigint unsigned NOT NULL,
    `api_token_id` bigint unsigned NULL,
    `resource_type` varchar(100) NOT NULL,
    `resource_id` varchar(255) NULL,
    `actions` json NOT NULL,
    `starts_at` timestamp NULL,
    `ends_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    KEY `access_scopes_subject_index` (`subject_type`, `subject_id`),
    KEY `access_scopes_resource_index` (`resource_type`, `resource_id`),
    KEY `access_scopes_window_index` (`starts_at`, `ends_at`),
    CONSTRAINT `access_scopes_api_token_id_foreign` FOREIGN KEY (`api_token_id`) REFERENCES `api_tokens` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `two_factor_authentications` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `user_id` bigint unsigned NOT NULL,
    `secret` text NOT NULL,
    `recovery_codes` text NOT NULL,
    `enabled_at` timestamp NULL,
    `confirmed_at` timestamp NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `two_factor_authentications_user_id_unique` (`user_id`),
    CONSTRAINT `two_factor_authentications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `email` varchar(255) NOT NULL,
    `token` varchar(255) NOT NULL,
    `created_at` timestamp NULL,
    PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
    `id` varchar(255) NOT NULL,
    `user_id` bigint unsigned NULL,
    `ip_address` varchar(45) NULL,
    `user_agent` text NULL,
    `payload` longtext NOT NULL,
    `last_activity` int NOT NULL,
    PRIMARY KEY (`id`),
    KEY `sessions_user_id_index` (`user_id`),
    KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `security_events` (
    `id` char(36) NOT NULL,
    `actor_type` varchar(30) NULL,
    `actor_id` bigint unsigned NULL,
    `event` varchar(100) NOT NULL,
    `subject_type` varchar(100) NULL,
    `subject_id` varchar(255) NULL,
    `request_id` char(36) NULL,
    `ip_address` varchar(45) NULL,
    `user_agent` text NULL,
    `success` tinyint(1) NOT NULL DEFAULT 1,
    `metadata` json NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `security_events_actor_index` (`actor_type`, `actor_id`),
    KEY `security_events_event_created_index` (`event`, `created_at`),
    KEY `security_events_request_id_index` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `actor_type` varchar(30) NULL,
    `actor_id` bigint unsigned NULL,
    `action` varchar(100) NOT NULL,
    `target_type` varchar(100) NULL,
    `target_id` varchar(255) NULL,
    `request_id` char(36) NULL,
    `metadata` json NULL,
    `created_at` timestamp NULL,
    `updated_at` timestamp NULL,
    PRIMARY KEY (`id`),
    KEY `audit_logs_actor_index` (`actor_type`, `actor_id`),
    KEY `audit_logs_target_index` (`target_type`, `target_id`),
    KEY `audit_logs_action_created_index` (`action`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
