-- Migration 0001: baseline
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.4
-- Target: MySQL 8.0.30+

-- 0001_baseline.sql
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `color` VARCHAR(20) NOT NULL DEFAULT '#cc785c',
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_deleted` (`is_deleted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `websites` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `url` VARCHAR(2048) NOT NULL,
  `domain` VARCHAR(255) NOT NULL,
  `cms` VARCHAR(100) NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_websites_project` (`project_id`),
  KEY `idx_websites_deleted` (`is_deleted`),
  CONSTRAINT `fk_websites_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audits` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `website_id` INT UNSIGNED NOT NULL,
  `project_id` INT UNSIGNED NOT NULL,
  `url` VARCHAR(2048) NOT NULL,
  `final_url` VARCHAR(2048) NULL,
  `cms` VARCHAR(100) NULL,
  `response_time_ms` INT NULL,
  `page_size_kb` DECIMAL(10,2) NULL,
  `score_overall` DECIMAL(5,2) NULL,
  `score_seo` DECIMAL(5,2) NULL,
  `score_geo` DECIMAL(5,2) NULL,
  `score_security` DECIMAL(5,2) NULL,
  `score_access` DECIMAL(5,2) NULL,
  `score_bp` DECIMAL(5,2) NULL,
  `total_issues` INT NOT NULL DEFAULT 0,
  `critical_issues` INT NOT NULL DEFAULT 0,
  `raw_json` LONGTEXT NULL,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audits_website` (`website_id`),
  KEY `idx_audits_project` (`project_id`),
  KEY `idx_audits_deleted` (`is_deleted`),
  KEY `idx_audits_created` (`created_at`),
  CONSTRAINT `fk_audits_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_audits_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_issues` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `audit_id` INT UNSIGNED NOT NULL,
  `website_id` INT UNSIGNED NOT NULL,
  `category` VARCHAR(50) NOT NULL,
  `check_id` VARCHAR(100) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `severity` ENUM('critical','warning','info') NOT NULL DEFAULT 'info',
  `status` ENUM('pass','fail') NOT NULL DEFAULT 'pass',
  `detail` TEXT NULL,
  `fix_hint` TEXT NULL,
  `deduction` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_issues_audit` (`audit_id`),
  KEY `idx_issues_website` (`website_id`),
  KEY `idx_issues_category` (`category`),
  KEY `idx_issues_deleted` (`is_deleted`),
  CONSTRAINT `fk_issues_audit` FOREIGN KEY (`audit_id`) REFERENCES `audits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_issues_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_recommendations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `audit_id` INT UNSIGNED NOT NULL,
  `website_id` INT UNSIGNED NOT NULL,
  `issue_id` INT UNSIGNED NULL,
  `priority` VARCHAR(20) NOT NULL DEFAULT 'medium',
  `category` VARCHAR(50) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `suggested_fix` TEXT NULL,
  `estimated_score_increase` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `effort` VARCHAR(20) NOT NULL DEFAULT 'medium',
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_recs_audit` (`audit_id`),
  KEY `idx_recs_website` (`website_id`),
  KEY `idx_recs_deleted` (`is_deleted`),
  CONSTRAINT `fk_recs_audit` FOREIGN KEY (`audit_id`) REFERENCES `audits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_recs_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recommendation_status` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recommendation_id` INT UNSIGNED NOT NULL,
  `website_id` INT UNSIGNED NOT NULL,
  `status` ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
  `resolved_at` TIMESTAMP NULL,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_recstatus_rec` (`recommendation_id`),
  KEY `idx_recstatus_website` (`website_id`),
  KEY `idx_recstatus_deleted` (`is_deleted`),
  CONSTRAINT `fk_recstatus_rec` FOREIGN KEY (`recommendation_id`) REFERENCES `audit_recommendations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_recstatus_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `website_id` INT UNSIGNED NOT NULL,
  `audit_id` INT UNSIGNED NOT NULL,
  `score_overall` DECIMAL(5,2) NULL,
  `score_seo` DECIMAL(5,2) NULL,
  `score_geo` DECIMAL(5,2) NULL,
  `score_security` DECIMAL(5,2) NULL,
  `score_access` DECIMAL(5,2) NULL,
  `score_bp` DECIMAL(5,2) NULL,
  `total_issues` INT NOT NULL DEFAULT 0,
  `critical_issues` INT NOT NULL DEFAULT 0,
  `audited_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_history_website` (`website_id`),
  KEY `idx_history_audit` (`audit_id`),
  KEY `idx_history_deleted` (`is_deleted`),
  KEY `idx_history_audited` (`audited_at`),
  CONSTRAINT `fk_history_website` FOREIGN KEY (`website_id`) REFERENCES `websites` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_history_audit` FOREIGN KEY (`audit_id`) REFERENCES `audits` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key_name` VARCHAR(100) NOT NULL,
  `value` TEXT NULL,
  `is_deleted` CHAR(1) NOT NULL DEFAULT 'N',
  `reserve_int1` INT NULL,
  `reserve_int2` INT NULL,
  `reserve_varchar1` VARCHAR(255) NULL,
  `reserve_varchar2` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_settings_key` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `crawl_jobs` (
  `id` VARCHAR(64) NOT NULL,
  `target_url` VARCHAR(2048) NOT NULL,
  `base_url` VARCHAR(2048) NOT NULL,
  `domain` VARCHAR(255) NOT NULL,
  `status` VARCHAR(50) NOT NULL DEFAULT 'running',
  `pages_crawled` INT UNSIGNED NOT NULL DEFAULT 0,
  `pages_queued` INT UNSIGNED NOT NULL DEFAULT 0,
  `pages_errored` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_depth_reached` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_time_seconds` FLOAT NOT NULL DEFAULT 0,
  `stop_reason` VARCHAR(50) NULL,
  `visited_urls_json` LONGTEXT NULL,
  `queue_state_json` LONGTEXT NULL,
  `errors_json` LONGTEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `crawl_pages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `crawl_job_id` VARCHAR(64) NOT NULL,
  `url` VARCHAR(2048) NOT NULL,
  `final_url` VARCHAR(2048) NOT NULL,
  `status_code` INT NOT NULL,
  `depth` INT UNSIGNED NOT NULL,
  `response_time_ms` INT NOT NULL DEFAULT 0,
  `size_bytes` INT NOT NULL DEFAULT 0,
  `is_html` TINYINT(1) NOT NULL DEFAULT 1,
  `title` VARCHAR(500) NULL,
  `description` TEXT NULL,
  `canonical` VARCHAR(2048) NULL,
  `parsed_json` LONGTEXT NULL,
  `raw_html` LONGTEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_crawlpages_job` (`crawl_job_id`),
  KEY `idx_crawlpages_url` (`url`(255)),
  CONSTRAINT `fk_crawlpages_job` FOREIGN KEY (`crawl_job_id`) REFERENCES `crawl_jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`key_name`, `value`) VALUES
  ('site_name', 'OptimAI'), ('fetch_timeout', '15'), ('max_sample_links', '3');

SET FOREIGN_KEY_CHECKS = 1;
