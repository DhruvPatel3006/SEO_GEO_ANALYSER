<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * One frontier entry.
 */
final readonly class FrontierItem
{
    public function __construct(
        public string $urlKey,
        public string $url,
        public int $depth,
        public int $priority = 5,
        public int $attempts = 1,
    ) {
    }
}
