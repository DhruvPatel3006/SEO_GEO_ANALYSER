<?php

declare(strict_types=1);

namespace OptimAI\Tests\Support;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\PageResponse;
use OptimAI\Domain\Crawl\PinnedFetcherInterface;
use OptimAI\Domain\Crawl\PinnedTarget;

final class FakePinnedFetcher implements PinnedFetcherInterface
{
    /** @var list<string> */
    public array $calls = [];

    public int $delayUs = 0;

    /** @param array<string, PageResponse> $responses */
    public function __construct(private readonly array $responses)
    {
    }

    public function fetch(string $url, CrawlConfig $config): PageResponse
    {
        $this->calls[] = $url;
        if ($this->delayUs > 0) {
            usleep($this->delayUs);
        }

        return $this->responses[$url] ?? new PageResponse(url: $url, finalUrl: $url, statusCode: 404);
    }

    public function fetchPinned(string $url, PinnedTarget $target, CrawlConfig $config): PageResponse
    {
        return $this->fetch($url, $config);
    }

    public function fetchPool(iterable $urls, CrawlConfig $config, callable $onComplete): void
    {
        foreach ($urls as $item) {
            $url = is_array($item) ? (string) $item['url'] : (string) $item;
            $onComplete($this->fetch($url, $config));
        }
    }
}
