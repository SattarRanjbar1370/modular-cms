-- Modular CMS schema contract 0002: core settings and module registry.
-- This file is independent from and must not modify 0001_identity_and_access.sql.

CREATE TABLE IF NOT EXISTS `settings` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `namespace` VARCHAR(100) NOT NULL,
    `key` VARCHAR(190) NOT NULL,
    `type` VARCHAR(30) NOT NULL,
    `value` LONGTEXT NULL,
    `default_value` LONGTEXT NULL,
    `validation_rules` JSON NULL,
    `description` TEXT NULL,
    `is_public` TINYINT(1) NOT NULL DEFAULT 1,
    `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0,
    `is_protected` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `settings_namespace_key_unique` (`namespace`, `key`),
    KEY `settings_namespace_public_index` (`namespace`, `is_public`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `setting_changes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_id` BIGINT UNSIGNED NULL,
    `namespace` VARCHAR(100) NOT NULL,
    `key` VARCHAR(190) NOT NULL,
    `actor_type` VARCHAR(30) NULL,
    `actor_id` BIGINT UNSIGNED NULL,
    `action` VARCHAR(50) NOT NULL,
    `old_value_hash` CHAR(64) NULL,
    `new_value_hash` CHAR(64) NULL,
    `old_value_present` TINYINT(1) NOT NULL DEFAULT 0,
    `new_value_present` TINYINT(1) NOT NULL DEFAULT 0,
    `metadata` JSON NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `setting_changes_setting_foreign` (`setting_id`),
    KEY `setting_changes_namespace_key_created_index` (`namespace`, `key`, `created_at`),
    KEY `setting_changes_actor_index` (`actor_type`, `actor_id`),
    CONSTRAINT `setting_changes_setting_foreign` FOREIGN KEY (`setting_id`) REFERENCES `settings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `modules` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(100) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `version` VARCHAR(50) NOT NULL,
    `description` TEXT NULL,
    `service_provider` VARCHAR(255) NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'enabled',
    `config` JSON NULL,
    `is_core` TINYINT(1) NOT NULL DEFAULT 0,
    `installed_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `modules_slug_unique` (`slug`),
    KEY `modules_status_core_index` (`status`, `is_core`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
