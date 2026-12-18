-- Migration 0003: jobs unification
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.6
-- Target: MySQL 8.0.30+

-- 0003_jobs_unification.sql
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(50) NOT NULL,
  `status` ENUM('queued','running','succeeded','failed','cancelled','expired') NOT NULL DEFAULT 'queued',
  `priority` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `dedupe_key` VARCHAR(191) NULL,
  `payload_json` JSON NOT NULL,
  `result_json` JSON NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `available_at` DATETIME NOT NULL,
  `locked_by` VARCHAR(100) NULL,
  `locked_at` DATETIME NULL,
  `heartbeat_at` DATETIME NULL,
  `started_at` DATETIME NULL,
  `finished_at` DATETIME NULL,
  `cancel_requested` TINYINT(1) NOT NULL DEFAULT 0,
  `error_code` VARCHAR(50) NULL,
  `error_message` VARCHAR(1000) NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jobs_dedupe` (`dedupe_key`),
  KEY `idx_jobs_claim` (`status`, `available_at`, `priority`),
  KEY `idx_jobs_locked` (`locked_by`, `heartbeat_at`),
  KEY `idx_jobs_created_by` (`created_by`, `created_at`),
  CONSTRAINT `fk_jobs_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `crawl_jobs`
  ADD COLUMN `job_id` BIGINT UNSIGNED NULL AFTER `id`,
  ADD COLUMN `policy_json` JSON NULL AFTER `domain`,
  ADD COLUMN `pages_indexed` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `pages_crawled`,
  ADD COLUMN `bytes_downloaded` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `pages_errored`,
  ADD COLUMN `user_agent` VARCHAR(255) NULL AFTER `domain`;

-- Backfill one jobs row per legacy crawl job.
INSERT INTO `jobs` (`type`, `status`, `payload_json`, `attempts`, `max_attempts`,
                    `available_at`, `started_at`, `finished_at`, `created_at`)
SELECT 'audit.run',
       CASE `status` WHEN 'completed' THEN 'succeeded'
                     WHEN 'errored'   THEN 'failed'
                     WHEN 'paused'    THEN 'queued'
                     ELSE 'running' END,
       JSON_OBJECT('legacy_crawl_job_id', `id`, 'domain', `domain`),
       1, 1, `created_at`, `created_at`,
       IF(`status` IN ('completed','errored'), `updated_at`, NULL),
       `created_at`
FROM `crawl_jobs`
WHERE `job_id` IS NULL;

UPDATE `crawl_jobs` cj
JOIN `jobs` j
  ON j.`type` = 'audit.run'
 AND JSON_UNQUOTE(JSON_EXTRACT(j.`payload_json`, '$.legacy_crawl_job_id')) = CAST(cj.`id` AS CHAR)
SET cj.`job_id` = j.`id`
WHERE cj.`job_id` IS NULL;

ALTER TABLE `crawl_jobs`
  -- Nullable on purpose: legacy synchronous crawls (pre-cutover UI) have no
  -- queue job. Every worker-created crawl sets it. Tighten to NOT NULL only
  -- after the legacy crawler is retired.
  MODIFY `job_id` BIGINT UNSIGNED NULL,
  ADD UNIQUE KEY `uk_crawl_jobs_job` (`job_id`),
  ADD KEY `idx_crawl_jobs_status` (`status`, `updated_at`),
  ADD CONSTRAINT `fk_crawl_jobs_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE;
