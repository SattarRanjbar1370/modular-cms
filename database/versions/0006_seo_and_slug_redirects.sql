-- Modular CMS schema contract 0006: content SEO metadata and permanent slug redirects.
-- Adds nullable fields so existing content and snapshots remain valid.

ALTER TABLE `posts`
    ADD COLUMN `meta_robots` VARCHAR(24) NULL,
    ADD COLUMN `og_title` VARCHAR(255) NULL,
    ADD COLUMN `og_description` TEXT NULL,
    ADD COLUMN `og_image_url` VARCHAR(2048) NULL;

ALTER TABLE `pages`
    ADD COLUMN `meta_robots` VARCHAR(24) NULL,
    ADD COLUMN `og_title` VARCHAR(255) NULL,
    ADD COLUMN `og_description` TEXT NULL,
    ADD COLUMN `og_image_url` VARCHAR(2048) NULL;

ALTER TABLE `categories`
    ADD COLUMN `meta_title` VARCHAR(255) NULL,
    ADD COLUMN `meta_description` TEXT NULL,
    ADD COLUMN `canonical_url` VARCHAR(2048) NULL,
    ADD COLUMN `meta_robots` VARCHAR(24) NULL,
    ADD COLUMN `og_title` VARCHAR(255) NULL,
    ADD COLUMN `og_description` TEXT NULL,
    ADD COLUMN `og_image_url` VARCHAR(2048) NULL;

ALTER TABLE `tags`
    ADD COLUMN `meta_title` VARCHAR(255) NULL,
    ADD COLUMN `meta_description` TEXT NULL,
    ADD COLUMN `canonical_url` VARCHAR(2048) NULL,
    ADD COLUMN `meta_robots` VARCHAR(24) NULL,
    ADD COLUMN `og_title` VARCHAR(255) NULL,
    ADD COLUMN `og_description` TEXT NULL,
    ADD COLUMN `og_image_url` VARCHAR(2048) NULL;

CREATE TABLE `content_slug_redirects` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `content_type` VARCHAR(16) NOT NULL,
    `content_id` BIGINT UNSIGNED NOT NULL,
    `old_slug` VARCHAR(190) NOT NULL,
    `target_slug` VARCHAR(190) NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `content_slug_redirect_type_old_unique` (`content_type`, `old_slug`),
    KEY `content_slug_redirect_content_index` (`content_type`, `content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
