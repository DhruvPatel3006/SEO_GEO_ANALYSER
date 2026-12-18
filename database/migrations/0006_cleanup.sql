-- Migration 0006: cleanup
-- Source: SEO & GEO Analyzer Production Blueprint v2.0, section 23.9
-- Target: MySQL 8.0.30+

-- 0006_cleanup.sql  (requires code already reading deleted_at)
SET NAMES utf8mb4;

UPDATE `projects`              SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', COALESCE(`updated_at`,`created_at`), NULL));
UPDATE `websites`              SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', COALESCE(`updated_at`,`created_at`), NULL));
UPDATE `audits`                SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', COALESCE(`updated_at`,`created_at`), NULL));
UPDATE `audit_issues`          SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', `created_at`, NULL));
UPDATE `audit_recommendations` SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', `created_at`, NULL));
UPDATE `recommendation_status` SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', `created_at`, NULL));
UPDATE `audit_history`         SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', `audited_at`, NULL));
UPDATE `settings`              SET `deleted_at` = COALESCE(`deleted_at`, IF(`is_deleted`='Y', COALESCE(`updated_at`,`created_at`), NULL));

ALTER TABLE `projects`              DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `websites`              DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `audits`                DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `audit_issues`          DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `audit_recommendations` DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `recommendation_status` DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `audit_history`         DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;
ALTER TABLE `settings`              DROP COLUMN `is_deleted`, DROP COLUMN `reserve_int1`, DROP COLUMN `reserve_int2`, DROP COLUMN `reserve_varchar1`, DROP COLUMN `reserve_varchar2`;

-- The legacy crawl engine still writes its checkpoint columns during the
-- strangler migration, so visited_urls_json, queue_state_json and errors_json
-- are retained here. They are dropped in a post-cutover migration once the v4
-- crawler (which persists state in crawl_frontier) fully replaces the legacy
-- engine. Keeping them costs little and keeps synchronous audits working.

