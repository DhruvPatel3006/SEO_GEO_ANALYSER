-- Migration 0002: users tenancy softdelete
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.5
-- Target: MySQL 8.0.30+

-- 0002_users_tenancy_softdelete.sql
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `role` ENUM('user','admin') NOT NULL DEFAULT 'user',
  `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Disabled system account owns data created before multi-user support.
INSERT INTO `users` (`email`, `password_hash`, `name`, `role`, `status`)
SELECT 'system@localhost', '!', 'System', 'admin', 'disabled'
WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `email` = 'system@localhost');

SET @system_user_id := (SELECT `id` FROM `users` WHERE `email` = 'system@localhost');

ALTER TABLE `projects`
  ADD COLUMN `user_id` INT UNSIGNED NULL AFTER `id`,
  ADD COLUMN `max_pages` INT UNSIGNED NOT NULL DEFAULT 1000,
  ADD COLUMN `max_depth` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  ADD COLUMN `delay_ms` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
  ADD COLUMN `include_subdomains` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN `url_include_regex` VARCHAR(500) NULL,
  ADD COLUMN `url_exclude_regex` VARCHAR(500) NULL,
  ADD COLUMN `user_agent_suffix` VARCHAR(100) NULL,
  ADD CONSTRAINT `chk_projects_max_pages` CHECK (`max_pages` BETWEEN 1 AND 50000),
  ADD CONSTRAINT `chk_projects_max_depth` CHECK (`max_depth` BETWEEN 1 AND 20),
  ADD CONSTRAINT `chk_projects_delay` CHECK (`delay_ms` BETWEEN 0 AND 30000);

UPDATE `projects` SET `user_id` = @system_user_id WHERE `user_id` IS NULL;

ALTER TABLE `projects`
  MODIFY `user_id` INT UNSIGNED NOT NULL,
  ADD KEY `idx_projects_user` (`user_id`),
  ADD CONSTRAINT `fk_projects_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- deleted_at becomes authoritative. is_deleted is kept in sync by deployment order
-- (see 23.3) and dropped in 0006.
ALTER TABLE `projects`            ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_projects_deleted_at` (`deleted_at`);
ALTER TABLE `websites`            ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_websites_deleted_at` (`deleted_at`);
ALTER TABLE `audits`              ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_audits_deleted_at` (`deleted_at`);
ALTER TABLE `audit_issues`        ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_issues_deleted_at` (`deleted_at`);
ALTER TABLE `audit_recommendations` ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_recs_deleted_at` (`deleted_at`);
ALTER TABLE `recommendation_status` ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_recstatus_deleted_at` (`deleted_at`);
ALTER TABLE `audit_history`       ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_history_deleted_at` (`deleted_at`);
ALTER TABLE `settings`            ADD COLUMN `deleted_at` DATETIME NULL AFTER `is_deleted`, ADD KEY `idx_settings_deleted_at` (`deleted_at`);

UPDATE `projects`              SET `deleted_at` = COALESCE(`updated_at`, `created_at`) WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `websites`              SET `deleted_at` = COALESCE(`updated_at`, `created_at`) WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `audits`                SET `deleted_at` = COALESCE(`updated_at`, `created_at`) WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `audit_issues`          SET `deleted_at` = `created_at` WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `audit_recommendations` SET `deleted_at` = `created_at` WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `recommendation_status` SET `deleted_at` = `created_at` WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `audit_history`         SET `deleted_at` = `audited_at` WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
UPDATE `settings`              SET `deleted_at` = COALESCE(`updated_at`, `created_at`) WHERE `is_deleted` = 'Y' AND `deleted_at` IS NULL;
