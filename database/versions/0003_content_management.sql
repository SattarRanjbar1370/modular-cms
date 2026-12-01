-- Modular CMS schema contract 0003: content, taxonomy, revisions and idempotency.
-- This file is independent from 0001_identity_and_access.sql and 0002_core_settings_and_modules.sql.

CREATE TABLE IF NOT EXISTS `categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(190) NOT NULL,
    `description` TEXT NULL,
    `parent_id` BIGINT UNSIGNED NULL,
    `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), UNIQUE KEY `categories_slug_unique` (`slug`),
    KEY `categories_parent_deleted_index` (`parent_id`, `deleted_at`),
    CONSTRAINT `categories_parent_foreign` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tags` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(190) NOT NULL,
    `description` TEXT NULL,
    `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), UNIQUE KEY `tags_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `posts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(190) NOT NULL,
    `excerpt` TEXT NULL, `body` LONGTEXT NOT NULL, `body_format` VARCHAR(20) NOT NULL DEFAULT 'html',
    `author_type` VARCHAR(100) NOT NULL, `author_id` BIGINT UNSIGNED NOT NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'draft', `published_snapshot` JSON NULL,
    `featured_media_reference` VARCHAR(255) NULL, `meta_title` VARCHAR(255) NULL,
    `meta_description` TEXT NULL, `canonical_url` VARCHAR(2048) NULL,
    `comments_enabled` TINYINT(1) NOT NULL DEFAULT 1, `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `published_at` TIMESTAMP NULL, `scheduled_at` TIMESTAMP NULL, `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), UNIQUE KEY `posts_slug_unique` (`slug`),
    KEY `posts_status_publication_index` (`status`, `published_at`, `scheduled_at`), KEY `posts_author_index` (`author_type`, `author_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(190) NOT NULL,
    `body` LONGTEXT NOT NULL, `body_format` VARCHAR(20) NOT NULL DEFAULT 'html',
    `author_type` VARCHAR(100) NOT NULL, `author_id` BIGINT UNSIGNED NOT NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'draft', `published_snapshot` JSON NULL,
    `featured_media_reference` VARCHAR(255) NULL, `meta_title` VARCHAR(255) NULL,
    `meta_description` TEXT NULL, `canonical_url` VARCHAR(2048) NULL,
    `is_homepage` TINYINT(1) NOT NULL DEFAULT 0, `show_in_navigation` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0, `parent_id` BIGINT UNSIGNED NULL,
    `published_at` TIMESTAMP NULL, `scheduled_at` TIMESTAMP NULL, `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), UNIQUE KEY `pages_slug_unique` (`slug`),
    KEY `pages_status_publication_index` (`status`, `published_at`, `scheduled_at`), KEY `pages_author_index` (`author_type`, `author_id`),
    KEY `pages_parent_index` (`parent_id`), CONSTRAINT `pages_parent_foreign` FOREIGN KEY (`parent_id`) REFERENCES `pages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `category_post` (`post_id` BIGINT UNSIGNED NOT NULL, `category_id` BIGINT UNSIGNED NOT NULL, PRIMARY KEY (`post_id`, `category_id`), CONSTRAINT `category_post_post_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE, CONSTRAINT `category_post_category_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `post_tag` (`post_id` BIGINT UNSIGNED NOT NULL, `tag_id` BIGINT UNSIGNED NOT NULL, PRIMARY KEY (`post_id`, `tag_id`), CONSTRAINT `post_tag_post_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE, CONSTRAINT `post_tag_tag_foreign` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `content_revisions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `revisionable_type` VARCHAR(100) NOT NULL, `revisionable_id` BIGINT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL, `snapshot` JSON NOT NULL, `change_summary` TEXT NULL,
    `editor_type` VARCHAR(100) NOT NULL, `editor_id` BIGINT UNSIGNED NOT NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`), UNIQUE KEY `content_revisions_version_unique` (`revisionable_type`, `revisionable_id`, `version`),
    KEY `content_revisions_revisionable_index` (`revisionable_type`, `revisionable_id`), KEY `content_revisions_editor_index` (`editor_type`, `editor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `idempotency_keys` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `key` VARCHAR(100) NOT NULL, `actor_type` VARCHAR(100) NOT NULL, `actor_id` BIGINT UNSIGNED NOT NULL,
    `operation` VARCHAR(120) NOT NULL, `request_hash` CHAR(64) NOT NULL, `response_body` JSON NOT NULL, `status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    `expires_at` TIMESTAMP NOT NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), UNIQUE KEY `idempotency_actor_operation_unique` (`key`, `actor_type`, `actor_id`, `operation`), KEY `idempotency_keys_expires_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
