<?php

declare(strict_types=1);

namespace OptimAI\Http\Controllers;

use OptimAI\Domain\Job\DuplicateJobException;
use OptimAI\Domain\Job\QueueInterface;
use OptimAI\Http\HttpException;
use OptimAI\Http\JsonResponse;
use OptimAI\Http\Request;
use OptimAI\Http\ValidationException;
use OptimAI\Infrastructure\Persistence\WebsiteRepository;

/**
 * Enqueues audits. The HTTP request never crawls; it only creates a job.
 */
final class AuditController
{
    public function __construct(
        private readonly QueueInterface $queue,
        private readonly WebsiteRepository $websites,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function start(Request $request, array $user): JsonResponse
    {
        $input = $request->json();
        $websiteId = (int) ($input['website_id'] ?? 0);

        if ($websiteId <= 0) {
            throw new ValidationException(['website_id' => ['website_id is required and must be a positive integer.']]);
        }

        $website = $this->websites->findForUser($websiteId, (int) $user['id']);
        if ($website === null) {
            throw new HttpException(404, 'NOT_FOUND', 'Website not found.');
        }

        $payload = [
            'website_id' => $websiteId,
            'project_id' => (int) $website['project_id'],
            'user_id'    => (int) $user['id'],
        ];
        foreach (['max_pages' => [1, 50000], 'max_depth' => [1, 20], 'delay_ms' => [0, 30000]] as $key => [$min, $max]) {
            if (isset($input[$key])) {
                $value = (int) $input[$key];
                if ($value < $min || $value > $max) {
                    throw new ValidationException([$key => ["{$key} must be between {$min} and {$max}."]]);
                }
                $payload[$key] = $value;
            }
        }

        try {
            $jobId = $this->queue->push('audit.run', $payload, 'audit.run:' . $websiteId);
        } catch (DuplicateJobException) {
            throw new HttpException(
                409,
                'AUDIT_IN_PROGRESS',
                'An audit is already queued or running for this website.',
            );
        }

        return JsonResponse::ok([
            'job_id'     => $jobId,
            'status'     => 'queued',
            'status_url' => '/api/jobs/' . $jobId,
        ], 202);
    }
}
