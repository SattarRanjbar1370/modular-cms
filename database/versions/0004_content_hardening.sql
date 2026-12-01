-- Modular CMS schema contract 0004: atomic content revision counters.
-- Run after 0003_content_management.sql.

ALTER TABLE `posts` ADD COLUMN IF NOT EXISTS `revision_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `lock_version`;
ALTER TABLE `pages` ADD COLUMN IF NOT EXISTS `revision_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `lock_version`;
