<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Persistence;

use PDO;

/**
 * Read-only crawl telemetry used for job progress reporting.
 */
final class CrawlJobRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByJobId(int $jobId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM crawl_jobs WHERE job_id = ? ORDER BY created_at DESC LIMIT 1',
        );
        $stmt->execute([$jobId]);

        return $stmt->fetch() ?: null;
    }
}
