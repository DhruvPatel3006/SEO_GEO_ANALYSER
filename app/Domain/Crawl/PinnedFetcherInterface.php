<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\FetcherInterface;
use OptimAI\Core\PageResponse;

/**
 * Fetcher that accepts a pre-validated, pinned target so the connection
 * cannot be rebound to another address after validation.
 */
interface PinnedFetcherInterface extends FetcherInterface
{
    public function fetchPinned(string $url, PinnedTarget $target, CrawlConfig $config): PageResponse;
}
