<?php

declare(strict_types=1);

namespace OptimAI\Worker;

use OptimAI\Domain\Job\Job;
use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Persistence\WebsiteRepository;
use OptimAI\Support\Config;

/**
 * Executes one audit.run job: crawl, analyze, persist, report.
 *
 * Bridges the queue (new architecture) and the existing ScanService /
 * AuditPersistenceService (legacy namespace) during the migration.
 */
final class AuditJobHandler
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @param callable(): bool $isCancelRequested
     * @return array<string, mixed>
     */
    public function handle(Job $job, callable $isCancelRequested): array
    {
        if ($job->type !== 'audit.run') {
            throw new \RuntimeException("Unsupported job type: {$job->type}");
        }

        $websiteId = (int) ($job->payload['website_id'] ?? 0);
        $projectId = (int) ($job->payload['project_id'] ?? 0);
        $userId = (int) ($job->payload['user_id'] ?? 0);

        if ($websiteId <= 0 || $projectId <= 0 || $userId <= 0) {
            throw new \RuntimeException('Job payload is missing website_id, project_id or user_id.');
        }

        $website = (new WebsiteRepository(Connection::fromConfig($this->config)))
            ->findForUser($websiteId, $userId);
        if ($website === null) {
            throw new \RuntimeException('Website not found for the job owner.');
        }

        $maxPages = (int) ($job->payload['max_pages'] ?? $this->config->int('crawl.max_pages'));
        $crawlConfig = new \OptimAI\Core\CrawlConfig(
            maxPages: max(1, min(50000, $maxPages)),
            maxDepth: (int) ($job->payload['max_depth'] ?? $this->config->int('crawl.max_depth')),
            delayBetweenRequestsMs: (int) ($job->payload['delay_ms'] ?? $this->config->int('crawl.delay_ms')),
            jobId: $job->id,
        );

        $result = (new \OptimAI\Services\ScanService($crawlConfig))->scan((string) $website['url']);

        if ($isCancelRequested()) {
            throw new JobCancelledException();
        }

        $auditId = (new \OptimAI\Services\AuditPersistenceService())->persist($result, $websiteId, $projectId);

        // Link the audit to the queue job that produced it (unique, set-null FK).
        Connection::fromConfig($this->config)
            ->prepare('UPDATE audits SET job_id = ? WHERE id = ?')
            ->execute([$job->id, $auditId]);

        return [
            'audit_id'      => $auditId,
            'scores'        => $result['scores'] ?? [],
            'pages_crawled' => (int) ($result['crawl_stats']['pages_crawled'] ?? 0),
        ];
    }
}
