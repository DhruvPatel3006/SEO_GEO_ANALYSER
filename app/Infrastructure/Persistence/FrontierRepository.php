<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Persistence;

use OptimAI\Domain\Crawl\UrlCanonicalizer;
use PDO;

/**
 * Persistent crawl frontier backed by crawl_frontier.
 *
 * One worker owns a crawl job at a time, so claims use a plain FOR UPDATE
 * instead of SKIP LOCKED; queue-level leasing lives in the jobs table.
 */
final class FrontierRepository
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly PDO $db)
    {
    }

    public static function keyFor(string $url): string
    {
        return hash('sha256', UrlCanonicalizer::canonicalize($url));
    }

    public function seed(string $crawlJobId, string $url, int $depth, int $priority = 5): bool
    {
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO crawl_frontier (crawl_job_id, url_key, url, depth, priority)
             VALUES (?, ?, ?, ?, ?)',
        );
        $stmt->execute([$crawlJobId, self::keyFor($url), $url, $depth, $priority]);

        return $stmt->rowCount() > 0;
    }

    /** @return list<array{url_key: string, url: string, depth: int, priority: int, attempts: int}> */
    public function claimNext(string $crawlJobId, int $limit): array
    {
        $limit = max(1, $limit);
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare(
                "SELECT url_key, url, depth, priority, attempts
                   FROM crawl_frontier
                  WHERE crawl_job_id = ? AND state = 'queued'
                  ORDER BY priority ASC, enqueued_at ASC, url_key ASC
                  LIMIT {$limit}
                  FOR UPDATE",
            );
            $stmt->execute([$crawlJobId]);
            $rows = $stmt->fetchAll();

            if ($rows !== []) {
                $keys = array_column($rows, 'url_key');
                $placeholders = implode(',', array_fill(0, count($keys), '?'));
                $this->db->prepare(
                    "UPDATE crawl_frontier SET state = 'inflight', attempts = attempts + 1
                      WHERE crawl_job_id = ? AND url_key IN ({$placeholders})",
                )->execute([$crawlJobId, ...$keys]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return array_map(static fn (array $row): array => [
            'url_key'  => (string) $row['url_key'],
            'url'      => (string) $row['url'],
            'depth'    => (int) $row['depth'],
            'priority' => (int) $row['priority'],
            'attempts' => (int) $row['attempts'] + 1, // the UPDATE above incremented it
        ], $rows);
    }

    public function markDone(string $crawlJobId, string $urlKey): void
    {
        $this->db->prepare(
            "UPDATE crawl_frontier SET state = 'done' WHERE crawl_job_id = ? AND url_key = ?",
        )->execute([$crawlJobId, $urlKey]);
    }

    public function markFailed(string $crawlJobId, string $urlKey, string $errorCode): void
    {
        $this->db->prepare(
            "UPDATE crawl_frontier SET state = 'failed', error_code = ?
              WHERE crawl_job_id = ? AND url_key = ?",
        )->execute([$errorCode, $crawlJobId, $urlKey]);
    }

    /**
     * Record a redirect target as handled without queueing it.
     */
    public function markSeen(string $crawlJobId, string $url): void
    {
        $key = self::keyFor($url);
        $this->db->prepare(
            "INSERT IGNORE INTO crawl_frontier (crawl_job_id, url_key, url, depth, priority, state)
             VALUES (?, ?, ?, 0, 5, 'done')",
        )->execute([$crawlJobId, $key, $url]);
        $this->db->prepare(
            "UPDATE crawl_frontier SET state = 'done'
              WHERE crawl_job_id = ? AND url_key = ? AND state = 'queued'",
        )->execute([$crawlJobId, $key]);
    }

    /**
     * Reset in-flight rows after a crash. Rows over the attempt limit fail.
     *
     * @return int number of rows returned to the queue
     */
    public function requeueInflight(string $crawlJobId): int
    {
        $this->db->prepare(
            "UPDATE crawl_frontier SET state = 'failed', error_code = 'ATTEMPTS_EXHAUSTED'
              WHERE crawl_job_id = ? AND state = 'inflight' AND attempts >= ?",
        )->execute([$crawlJobId, self::MAX_ATTEMPTS]);

        $stmt = $this->db->prepare(
            "UPDATE crawl_frontier SET state = 'queued'
              WHERE crawl_job_id = ? AND state = 'inflight'",
        );
        $stmt->execute([$crawlJobId]);

        return $stmt->rowCount();
    }

    /**
     * Visited set for resume: finished frontier rows UNION every persisted
     * page (which includes non-HTML and error responses).
     *
     * @return array<string, true>
     */
    public function visitedKeys(string $crawlJobId): array
    {
        $stmt = $this->db->prepare(
            "SELECT url_key FROM crawl_frontier WHERE crawl_job_id = ? AND state IN ('done','failed')
             UNION
             SELECT url_key FROM crawl_pages WHERE crawl_job_id = ? AND url_key IS NOT NULL",
        );
        $stmt->execute([$crawlJobId, $crawlJobId]);

        $visited = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $key) {
            $visited[(string) $key] = true;
        }

        return $visited;
    }

    /** @return array{queued: int, inflight: int, done: int, failed: int, max_depth: int} */
    public function stats(string $crawlJobId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                COALESCE(SUM(state = 'queued'), 0)   AS queued,
                COALESCE(SUM(state = 'inflight'), 0) AS inflight,
                COALESCE(SUM(state = 'done'), 0)     AS done,
                COALESCE(SUM(state = 'failed'), 0)   AS failed,
                COALESCE(MAX(depth), 0)              AS max_depth
             FROM crawl_frontier WHERE crawl_job_id = ?",
        );
        $stmt->execute([$crawlJobId]);
        $row = $stmt->fetch() ?: [];

        return [
            'queued'    => (int) ($row['queued'] ?? 0),
            'inflight'  => (int) ($row['inflight'] ?? 0),
            'done'      => (int) ($row['done'] ?? 0),
            'failed'    => (int) ($row['failed'] ?? 0),
            'max_depth' => (int) ($row['max_depth'] ?? 0),
        ];
    }
}
