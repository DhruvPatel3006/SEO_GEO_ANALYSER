<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Final result of one crawl.
 */
final readonly class CrawlReport
{
    /**
     * @param array<string, string> $errors url => error code
     */
    public function __construct(
        public string $seedUrl,
        public string $stopReason,
        public int $pagesIndexed,
        public int $pagesErrored,
        public int $pagesSkipped,
        public int $queueDropped,
        public int $fetches,
        public float $seconds,
        public array $errors,
    ) {
    }

    public function isComplete(): bool
    {
        return $this->stopReason === 'complete';
    }
}
