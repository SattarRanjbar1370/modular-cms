-- Modular CMS schema version 0010: comments, contact messages and moderation history.
CREATE TABLE IF NOT EXISTS `comments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `content_type` VARCHAR(30) NOT NULL, `content_id` BIGINT UNSIGNED NOT NULL,
    `parent_id` BIGINT UNSIGNED NULL, `author_type` VARCHAR(30) NULL, `author_id` BIGINT UNSIGNED NULL,
    `guest_name` VARCHAR(150) NULL, `guest_email` VARCHAR(255) NULL, `body` TEXT NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending', `report_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `moderated_at` TIMESTAMP NULL, `moderated_by_type` VARCHAR(30) NULL, `moderated_by_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), KEY `comments_content_status_index` (`content_type`, `content_id`, `status`),
    KEY `comments_author_index` (`author_type`, `author_id`), KEY `comments_status_created_index` (`status`, `created_at`),
    CONSTRAINT `comments_parent_foreign` FOREIGN KEY (`parent_id`) REFERENCES `comments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `comment_reports` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `comment_id` BIGINT UNSIGNED NOT NULL,
    `reporter_type` VARCHAR(30) NULL, `reporter_id` BIGINT UNSIGNED NULL, `reason` VARCHAR(500) NOT NULL,
    `source_hash` CHAR(64) NULL, `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`), KEY `comment_reports_reporter_index` (`reporter_type`, `reporter_id`),
    CONSTRAINT `comment_reports_comment_foreign` FOREIGN KEY (`comment_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `sender_name` VARCHAR(150) NOT NULL,
    `sender_email` VARCHAR(255) NOT NULL, `subject` VARCHAR(255) NOT NULL, `body` TEXT NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'unread', `assigned_type` VARCHAR(30) NULL, `assigned_id` BIGINT UNSIGNED NULL,
    `source_ip_hash` CHAR(64) NULL, `replied_at` TIMESTAMP NULL, `archived_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, PRIMARY KEY (`id`),
    KEY `messages_status_created_index` (`status`, `created_at`), KEY `messages_assigned_index` (`assigned_type`, `assigned_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `message_replies` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `message_id` BIGINT UNSIGNED NOT NULL,
    `author_type` VARCHAR(30) NOT NULL, `author_id` BIGINT UNSIGNED NOT NULL, `body` TEXT NOT NULL,
    `delivery_status` VARCHAR(20) NOT NULL DEFAULT 'internal', `sent_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NULL, `updated_at` TIMESTAMP NULL, PRIMARY KEY (`id`), KEY `message_replies_author_index` (`author_type`, `author_id`),
    CONSTRAINT `message_replies_message_foreign` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `message_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `message_id` BIGINT UNSIGNED NOT NULL,
    `actor_type` VARCHAR(30) NULL, `actor_id` BIGINT UNSIGNED NULL, `action` VARCHAR(50) NOT NULL,
    `metadata` JSON NULL, `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`),
    KEY `message_events_actor_index` (`actor_type`, `actor_id`), KEY `message_events_message_created_index` (`message_id`, `created_at`),
    CONSTRAINT `message_events_message_foreign` FOREIGN KEY (`message_id`) REFERENCES `messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
