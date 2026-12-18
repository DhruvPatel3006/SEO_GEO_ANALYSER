<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Applies database/migrations/*.sql files exactly once, in filename order.
 *
 * MySQL DDL is not transactional, so a failing migration stops immediately and
 * reports the file and statement index; the operator restores from backup
 * before retrying (blueprint 23.3).
 */
final class MigrationRunner
{
    public function __construct(
        private readonly PDO $db,
        private readonly string $directory,
    ) {
    }

    /**
     * @param string|null $toVersion Apply only migrations up to and including this version (e.g. "0001")
     * @return list<string> versions applied during this run
     */
    public function migrate(?string $toVersion = null): array
    {
        $this->ensureTable();
        $applied = $this->appliedVersions();
        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $done = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            $number = substr($version, 0, 4);
            if ($toVersion !== null && strcmp($number, $toVersion) > 0) {
                break;
            }
            if (isset($applied[$version])) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Cannot read migration {$file}");
            }

            foreach (SqlSplitter::split($sql) as $index => $statement) {
                try {
                    $this->db->exec($statement);
                } catch (PDOException $e) {
                    throw new RuntimeException(
                        sprintf('Migration %s failed at statement %d: %s', $version, $index + 1, $e->getMessage()),
                        0,
                        $e,
                    );
                }
            }

            $this->db->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
            $done[] = $version;
        }

        return $done;
    }

    /** @return array<string, string> version => applied_at */
    public function status(): array
    {
        $this->ensureTable();
        $rows = $this->db->query('SELECT version, applied_at FROM schema_migrations ORDER BY version')->fetchAll();
        $status = [];
        foreach ($rows as $row) {
            $status[(string) $row['version']] = (string) $row['applied_at'];
        }

        return $status;
    }

    /** @return array<string, true> */
    private function appliedVersions(): array
    {
        $rows = $this->db->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $applied = [];
        foreach ($rows as $version) {
            $applied[(string) $version] = true;
        }

        return $applied;
    }

    private function ensureTable(): void
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }
}
