-- Migration 0005: audit evidence operations
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.8
-- Target: MySQL 8.0.30+

-- 0005_audit_evidence_operations.sql
SET NAMES utf8mb4;

ALTER TABLE `audits`
  ADD COLUMN `job_id` BIGINT UNSIGNED NULL AFTER `website_id`,
  ADD COLUMN `rubric_version` VARCHAR(10) NOT NULL DEFAULT '2.1' AFTER `critical_issues`,
  ADD COLUMN `ai_summary` TEXT NULL AFTER `raw_json`,
  ADD COLUMN `ai_model` VARCHAR(100) NULL AFTER `ai_summary`,
  ADD COLUMN `ai_prompt_version` VARCHAR(20) NULL AFTER `ai_model`,
  ADD COLUMN `ai_tokens_used` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `ai_prompt_version`,
  ADD COLUMN `ai_cost_micro_usd` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `ai_tokens_used`,
  ADD COLUMN `ai_generated_at` DATETIME NULL AFTER `ai_cost_micro_usd`,
  ADD UNIQUE KEY `uk_audits_job` (`job_id`),
  ADD CONSTRAINT `fk_audits_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL;

ALTER TABLE `audit_issues`
  ADD COLUMN `evidence_json` JSON NULL AFTER `detail`,
  ADD KEY `idx_issues_audit_status_cat` (`audit_id`, `status`, `category`),
  ADD KEY `idx_issues_check` (`check_id`);

UPDATE `audit_recommendations` SET `issue_id` = NULL
WHERE `issue_id` IS NOT NULL
  AND `issue_id` NOT IN (SELECT `id` FROM `audit_issues`);

ALTER TABLE `audit_recommendations`
  ADD CONSTRAINT `fk_recs_issue` FOREIGN KEY (`issue_id`) REFERENCES `audit_issues` (`id`) ON DELETE SET NULL;

-- Deduplicate history before uniqueness.
DELETE ah1 FROM `audit_history` ah1
JOIN `audit_history` ah2 ON ah1.`audit_id` = ah2.`audit_id` AND ah1.`id` < ah2.`id`;
ALTER TABLE `audit_history` ADD UNIQUE KEY `uk_history_audit` (`audit_id`);

-- Deduplicate recommendation status before uniqueness.
DELETE rs1 FROM `recommendation_status` rs1
JOIN `recommendation_status` rs2
  ON rs1.`recommendation_id` = rs2.`recommendation_id` AND rs1.`id` < rs2.`id`;

ALTER TABLE `recommendation_status`
  ADD COLUMN `resolved_by` INT UNSIGNED NULL AFTER `resolved_at`,
  ADD UNIQUE KEY `uk_recstatus_rec` (`recommendation_id`),
  ADD CONSTRAINT `fk_recstatus_user` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(40) NULL,
  `entity_id` BIGINT UNSIGNED NULL,
  `ip` VARBINARY(16) NULL,
  `user_agent` VARCHAR(255) NULL,
  `meta_json` JSON NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_auditlog_user` (`user_id`, `created_at`),
  KEY `idx_auditlog_entity` (`entity_type`, `entity_id`),
  KEY `idx_auditlog_created` (`created_at`),
  CONSTRAINT `fk_auditlog_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `generated_artifacts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `audit_id` INT UNSIGNED NOT NULL,
  `type` VARCHAR(30) NOT NULL,
  `filename` VARCHAR(255) NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `content_text` LONGTEXT NOT NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_artifacts_audit_type_hash` (`audit_id`, `type`, `content_hash`),
  KEY `idx_artifacts_audit` (`audit_id`),
  CONSTRAINT `fk_artifacts_audit` FOREIGN KEY (`audit_id`) REFERENCES `audits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_artifacts_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket_key` VARCHAR(191) NOT NULL,
  `window_start` DATETIME NOT NULL,
  `counter` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_ratelimits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id` VARCHAR(128) NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `data` MEDIUMBLOB NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  `ip` VARBINARY(16) NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_user` (`user_id`),
  KEY `idx_sessions_activity` (`last_activity`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
