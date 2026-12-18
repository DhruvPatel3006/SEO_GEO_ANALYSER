<?php

declare(strict_types=1);

namespace OptimAI\Domain\Job;

/**
 * Queue contract. The MySQL implementation is the only production adapter at
 * launch; a Redis adapter can be added without changing callers.
 */
interface QueueInterface
{
    /**
     * @param array<string, mixed> $payload
     * @throws DuplicateJobException when $dedupeKey is already active
     */
    public function push(
        string $type,
        array $payload,
        ?string $dedupeKey = null,
        int $priority = 5,
        int $maxAttempts = 3,
    ): int;

    public function claim(string $workerId): ?Job;

    public function heartbeat(int $jobId, string $workerId): bool;

    /** @param array<string, mixed> $result */
    public function complete(int $jobId, string $workerId, array $result): void;

    public function fail(int $jobId, string $workerId, string $errorCode, string $message): void;

    public function markCancelled(int $jobId, string $workerId): void;

    /** Return a job to the queue on graceful shutdown. */
    public function release(int $jobId, string $workerId): void;

    public function requestCancel(int $jobId, int $userId): bool;

    public function isCancelRequested(int $jobId): bool;

    public function find(int $jobId): ?Job;

    /**
     * @return array{queued: int, running: int, failed: int, oldest_queued_age_seconds: int}
     */
    public function stats(): array;
}
