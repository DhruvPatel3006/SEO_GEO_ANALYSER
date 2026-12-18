<?php

declare(strict_types=1);

namespace OptimAI\Http\Controllers;

use OptimAI\Domain\Job\Job;
use OptimAI\Domain\Job\QueueInterface;
use OptimAI\Http\HttpException;
use OptimAI\Http\JsonResponse;
use OptimAI\Infrastructure\Persistence\CrawlJobRepository;

/**
 * Job status and cancellation, scoped to the job owner (or an admin).
 */
final class JobController
{
    public function __construct(
        private readonly QueueInterface $queue,
        private readonly CrawlJobRepository $crawlJobs,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function show(int $jobId, array $user): JsonResponse
    {
        $job = $this->ownedJob($jobId, $user);
        $telemetry = $this->crawlJobs->findByJobId($job->id);

        $pagesCrawled = (int) ($telemetry['pages_crawled'] ?? 0);
        $maxPages = (int) ($job->payload['max_pages'] ?? 0);

        $progress = [
            'phase'         => $this->phase($job, $telemetry !== null),
            'pages_crawled' => $pagesCrawled,
            'pages_queued'  => (int) ($telemetry['pages_queued'] ?? 0),
            'pages_errored' => (int) ($telemetry['pages_errored'] ?? 0),
            'percent'       => $maxPages > 0 ? min(99, (int) round($pagesCrawled / $maxPages * 100)) : null,
        ];

        return JsonResponse::ok($job->toArray() + ['progress' => $progress]);
    }

    /** @param array<string, mixed> $user */
    public function cancel(int $jobId, array $user): JsonResponse
    {
        $this->ownedJob($jobId, $user);

        if (!$this->queue->requestCancel($jobId, (int) $user['id'])) {
            throw new HttpException(409, 'NOT_RUNNING', 'Job is not queued or running.');
        }

        return JsonResponse::ok(['id' => $jobId, 'status' => 'cancel_requested'], 202);
    }

    /** @param array<string, mixed> $user */
    private function ownedJob(int $jobId, array $user): Job
    {
        $job = $this->queue->find($jobId);
        $isOwner = $job !== null && (int) ($job->payload['user_id'] ?? 0) === (int) $user['id'];
        $isAdmin = ($user['role'] ?? '') === 'admin';

        if ($job === null || (!$isOwner && !$isAdmin)) {
            throw new HttpException(404, 'NOT_FOUND', 'Job not found.');
        }

        return $job;
    }

    private function phase(Job $job, bool $hasTelemetry): string
    {
        return match ($job->status) {
            'queued'    => 'queued',
            'running'   => $hasTelemetry ? 'crawling' : 'starting',
            'succeeded' => 'done',
            'cancelled' => 'cancelled',
            'failed'    => 'failed',
            default     => $job->status,
        };
    }
}
