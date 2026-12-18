<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Effective crawl policy for one audit (blueprint 5.12). Persisted with the
 * crawl job so an audit is reproducible.
 */
final readonly class CrawlPolicy
{
    /** @var list<string> */
    public array $blockedExtensions;

    /**
     * @param list<string>|null $blockedExtensions
     */
    public function __construct(
        public int $maxPages = 1000,
        public int $maxDepth = 5,
        public int $maxSeconds = 1800,
        public int $concurrency = 10,
        public int $delayMs = 200,
        public int $maxQueue = 10000,
        public int $maxBytes = 10485760,
        public bool $includeSubdomains = true,
        public ?string $includeRegex = null,
        public ?string $excludeRegex = null,
        public string $userAgent = 'OptimAIBot/4.0 (+https://github.com/Jay007mach/SEO_GEO_Analyzer)',
        ?array $blockedExtensions = null,
    ) {
        $this->blockedExtensions = $blockedExtensions ?? [
            '.pdf', '.jpg', '.jpeg', '.png', '.gif', '.svg', '.webp', '.css', '.js',
            '.zip', '.mp4', '.mp3', '.woff', '.woff2', '.ico', '.xml', '.json',
        ];
    }

    public function isValid(): bool
    {
        return $this->maxPages >= 1 && $this->maxPages <= 50000
            && $this->maxDepth >= 1 && $this->maxDepth <= 20
            && $this->delayMs >= 0 && $this->delayMs <= 30000
            && $this->maxQueue >= 1
            && $this->maxBytes >= 1024;
    }
}
