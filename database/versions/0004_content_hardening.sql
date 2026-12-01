-- Modular CMS schema contract 0004: atomic content revision counters.
-- Run once after 0003_content_management.sql. The future SQL runner must
-- record applied versions and preflight existing columns during upgrades;
-- MySQL 8.4 does not support ADD COLUMN IF NOT EXISTS in this form.

ALTER TABLE `posts` ADD COLUMN `revision_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `lock_version`;
ALTER TABLE `pages` ADD COLUMN `revision_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `lock_version`;
