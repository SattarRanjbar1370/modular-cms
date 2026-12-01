-- Modular CMS schema contract 0005: declarative module registry metadata.
-- This version extends 0002 without executing service providers or external code.
-- The future SQL runner applies each version once and must preflight columns
-- for upgrades; MySQL 8.4 does not support ADD COLUMN IF NOT EXISTS here.

ALTER TABLE `modules` ADD COLUMN `dependencies` JSON NULL;
ALTER TABLE `modules` ADD COLUMN `minimum_core_version` VARCHAR(50) NULL;
ALTER TABLE `modules` ADD COLUMN `permissions` JSON NULL;
ALTER TABLE `modules` ADD COLUMN `settings` JSON NULL;
ALTER TABLE `modules` ADD COLUMN `services` JSON NULL;
ALTER TABLE `modules` ADD COLUMN `events` JSON NULL;
ALTER TABLE `modules` ADD COLUMN `health_status` VARCHAR(20) NOT NULL DEFAULT 'unknown';
ALTER TABLE `modules` ADD COLUMN `health_details` JSON NULL;
