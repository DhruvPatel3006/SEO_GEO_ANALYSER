-- Migration 0004: crawl v4
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.7
-- Target: MySQL 8.0.30+

-- 0004_crawl_v4.sql
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `crawl_frontier` (
  `crawl_job_id` VARCHAR(64) NOT NULL,
  `url_key` CHAR(64) NOT NULL COMMENT 'SHA-256 hex of canonical URL',
  `url` VARCHAR(2048) NOT NULL,
  `depth` SMALLINT UNSIGNED NOT NULL,
  `priority` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `state` ENUM('queued','inflight','done','failed') NOT NULL DEFAULT 'queued',
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `error_code` VARCHAR(50) NULL,
  `enqueued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`crawl_job_id`, `url_key`),
  KEY `idx_frontier_state` (`crawl_job_id`, `state`, `priority`, `enqueued_at`),
  CONSTRAINT `fk_frontier_crawl` FOREIGN KEY (`crawl_job_id`) REFERENCES `crawl_jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `crawl_pages`
  ADD COLUMN `url_key` CHAR(64) NULL AFTER `crawl_job_id`,
  ADD COLUMN `content_type` VARCHAR(120) NULL AFTER `is_html`,
  ADD COLUMN `content_hash` CHAR(64) NULL AFTER `content_type`,
  ADD COLUMN `headers_json` JSON NULL AFTER `parsed_json`,
  ADD COLUMN `is_indexable` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_html`;

-- Deduplicate before adding the unique key.
DELETE cp1 FROM `crawl_pages` cp1
JOIN `crawl_pages` cp2
  ON cp1.`crawl_job_id` = cp2.`crawl_job_id`
 AND cp1.`url` = cp2.`url`
 AND cp1.`id` < cp2.`id`;

UPDATE `crawl_pages` SET `url_key` = SHA2(`url`, 256) WHERE `url_key` IS NULL;

-- url_key stays NULLABLE during the strangler migration: the legacy crawler
-- does not set it, while the v4 crawler always does. Tighten to NOT NULL after
-- the legacy crawl engine is retired.
ALTER TABLE `crawl_pages`
  ADD UNIQUE KEY `uk_crawlpages_job_urlkey` (`crawl_job_id`, `url_key`),
  ADD KEY `idx_crawlpages_hash` (`content_hash`);

-- Non-HTML and error responses are persisted too, so resume can reconstruct
-- every visited URL. final_url must therefore be the requested URL on errors.
ALTER TABLE `crawl_pages` MODIFY `final_url` VARCHAR(2048) NOT NULL;
