<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Queue;

use OptimAI\Domain\Job\DuplicateJobException;
use OptimAI\Domain\Job\Job;
use OptimAI\Domain\Job\QueueInterface;
use PDO;
use PDOException;

/**
 * MySQL 8 queue using FOR UPDATE SKIP LOCKED.
 *
 * The jobs table is the single source of truth for leasing, heartbeats,
 * retries and cancellation. Local MariaDB servers older than 10.6 lack
 * SKIP LOCKED; the claim then falls back to a plain FOR UPDATE (serialized),
 * which is correct but slower. Production targets MySQL 8.0.
 */
final class MysqlQueue implements QueueInterface
{
    private readonly bool $skipLocked;

    public function __construct(private readonly PDO $db)
    {
        $version = (string) $db->getAttribute(PDO::ATTR_SERVER_VERSION);
        $this->skipLocked = self::supportsSkipLocked($version);
    }

    public static function supportsSkipLocked(string $version): bool
    {
        if (preg_match('/(\d+\.\d+\.\d+)/', $version, $m) !== 1) {
            return false;
        }
        $numeric = $m[1];

        return stripos($version, 'mariadb') !== false
            ? version_compare($numeric, '10.6.0', '>=')
            : version_compare($numeric, '8.0.0', '>=');
    }

    public function push(
        string $type,
        array $payload,
        ?string $dedupeKey = null,
        int $priority = 5,
        int $maxAttempts = 3,
    ): int {
        $userId = $payload['user_id'] ?? null;

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO jobs
                    (type, status, priority, dedupe_key, payload_json, attempts, max_attempts, available_at, created_by, created_at)
                 VALUES (?, 'queued', ?, ?, ?, 0, ?, NOW(), ?, NOW())",
            );
            $stmt->execute([
                $type,
                $priority,
                $dedupeKey,
                json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $maxAttempts,
                is_int($userId) ? $userId : null,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && $dedupeKey !== null
                && str_contains($e->getMessage(), 'uk_jobs_dedupe')) {
                throw new DuplicateJobException($dedupeKey);
            }
            throw $e;
        }

        return (int) $this->db->lastInsertId();
    }

    public function claim(string $workerId): ?Job
    {
        $this->db->beginTransaction();

        try {
            $select = "SELECT id FROM jobs
                        WHERE status = 'queued' AND available_at <= NOW()
                        ORDER BY priority ASC, id ASC
                        LIMIT 1 FOR UPDATE" . ($this->skipLocked ? ' SKIP LOCKED' : '');
            $id = $this->db->query($select)->fetchColumn();

            if ($id === false) {
                $this->db->commit();

                return null;
            }

            $this->db->prepare(
                "UPDATE jobs
                    SET status = 'running', locked_by = ?, locked_at = NOW(), heartbeat_at = NOW(),
                        attempts = attempts + 1, started_at = COALESCE(started_at, NOW())
                  WHERE id = ?",
            )->execute([$workerId, $id]);

            $stmt = $this->db->prepare('SELECT * FROM jobs WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return is_array($row) ? Job::fromRow($row) : null;
    }

    public function heartbeat(int $jobId, string $workerId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE jobs SET heartbeat_at = NOW()
              WHERE id = ? AND locked_by = ? AND status = 'running'",
        );
        $stmt->execute([$jobId, $workerId]);

        return $stmt->rowCount() > 0;
    }

    public function complete(int $jobId, string $workerId, array $result): void
    {
        $this->db->prepare(
            "UPDATE jobs
                SET status = 'succeeded', finished_at = NOW(), locked_by = NULL,
                    heartbeat_at = NULL, dedupe_key = NULL, result_json = ?
              WHERE id = ? AND locked_by = ?",
        )->execute([
            json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $jobId,
            $workerId,
        ]);
    }

    public function fail(int $jobId, string $workerId, string $errorCode, string $message): void
    {
        $job = $this->find($jobId);
        $attempts = $job->attempts ?? 1;
        $backoff = min(600, 60 * (2 ** max(0, $attempts - 1)));

        $stmt = $this->db->prepare(
            "UPDATE jobs
                SET status = IF(attempts >= max_attempts, 'failed', 'queued'),
                    available_at = IF(attempts >= max_attempts, available_at, NOW() + INTERVAL {$backoff} SECOND),
                    error_code = ?, error_message = ?,
                    locked_by = NULL, heartbeat_at = NULL,
                    finished_at = IF(attempts >= max_attempts, NOW(), NULL),
                    dedupe_key = IF(attempts >= max_attempts, dedupe_key, NULL)
              WHERE id = ? AND locked_by = ?",
        );
        $stmt->execute([$errorCode, mb_substr($message, 0, 1000), $jobId, $workerId]);
    }

    public function markCancelled(int $jobId, string $workerId): void
    {
        $this->db->prepare(
            "UPDATE jobs
                SET status = 'cancelled', finished_at = NOW(), locked_by = NULL,
                    heartbeat_at = NULL, dedupe_key = NULL
              WHERE id = ? AND locked_by = ?",
        )->execute([$jobId, $workerId]);
    }

    public function release(int $jobId, string $workerId): void
    {
        $this->db->prepare(
            "UPDATE jobs
                SET status = 'queued', locked_by = NULL, heartbeat_at = NULL, available_at = NOW()
              WHERE id = ? AND locked_by = ? AND status = 'running'",
        )->execute([$jobId, $workerId]);
    }

    public function requestCancel(int $jobId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE jobs SET cancel_requested = 1
              WHERE id = ? AND status IN ('queued','running') AND created_by = ?",
        );
        $stmt->execute([$jobId, $userId]);
        if ($stmt->rowCount() === 0) {
            return false;
        }

        $this->db->prepare(
            "UPDATE jobs SET status = 'cancelled', finished_at = NOW(), dedupe_key = NULL
              WHERE id = ? AND status = 'queued'",
        )->execute([$jobId]);

        return true;
    }

    public function isCancelRequested(int $jobId): bool
    {
        $stmt = $this->db->prepare('SELECT cancel_requested FROM jobs WHERE id = ?');
        $stmt->execute([$jobId]);

        return (bool) $stmt->fetchColumn();
    }

    public function find(int $jobId): ?Job
    {
        $stmt = $this->db->prepare('SELECT * FROM jobs WHERE id = ?');
        $stmt->execute([$jobId]);
        $row = $stmt->fetch();

        return is_array($row) ? Job::fromRow($row) : null;
    }

    public function findByDedupeKey(string $dedupeKey): ?Job
    {
        $stmt = $this->db->prepare('SELECT * FROM jobs WHERE dedupe_key = ? LIMIT 1');
        $stmt->execute([$dedupeKey]);
        $row = $stmt->fetch();

        return is_array($row) ? Job::fromRow($row) : null;
    }

    public function stats(): array
    {
        $row = $this->db->query(
            "SELECT
                COALESCE(SUM(status = 'queued'), 0) AS queued,
                COALESCE(SUM(status = 'running'), 0) AS running,
                COALESCE(SUM(status = 'failed'), 0) AS failed,
                COALESCE(MIN(CASE WHEN status = 'queued'
                    THEN TIMESTAMPDIFF(SECOND, created_at, NOW()) END), 0) AS oldest_queued_age_seconds
             FROM jobs",
        )->fetch();

        return [
            'queued'                  => (int) ($row['queued'] ?? 0),
            'running'                 => (int) ($row['running'] ?? 0),
            'failed'                  => (int) ($row['failed'] ?? 0),
            'oldest_queued_age_seconds' => (int) ($row['oldest_queued_age_seconds'] ?? 0),
        ];
    }

    /**
     * Requeue or fail jobs whose worker heartbeat expired. Returns affected rows.
     */
    public function reapStale(int $afterSeconds = 180): int
    {
        $afterSeconds = max(30, $afterSeconds);

        return $this->db->exec(
            "UPDATE jobs
                SET status = IF(attempts >= max_attempts, 'failed', 'queued'),
                    available_at = NOW(),
                    error_code = 'LEASE_EXPIRED',
                    error_message = 'Worker heartbeat expired',
                    locked_by = NULL, heartbeat_at = NULL,
                    finished_at = IF(attempts >= max_attempts, NOW(), NULL)
              WHERE status = 'running'
                AND heartbeat_at < NOW() - INTERVAL {$afterSeconds} SECOND",
        );
    }
}
