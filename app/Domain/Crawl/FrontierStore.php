<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Frontier persistence contract. The MySQL implementation is
 * Infrastructure\Persistence\FrontierRepository; an in-memory implementation
 * backs the unit tests.
 */
interface FrontierStore
{
    /**
     * Add a URL unless its canonical key is already known.
     *
     * @return bool true when newly added
     */
    public function seed(string $url, int $depth, int $priority = 5): bool;

    /** @return list<FrontierItem> */
    public function claimNext(int $limit): array;

    public function markDone(string $urlKey): void;

    public function markFailed(string $urlKey, string $errorCode): void;

    /** Record a URL as already handled without queueing it (redirect targets). */
    public function markSeen(string $url): void;

    /** @return array{queued: int, inflight: int, done: int, failed: int} */
    public function stats(): array;
}
