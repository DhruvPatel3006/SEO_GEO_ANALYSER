<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

use OptimAI\Core\PageResponse;

/**
 * Receives every fetch outcome from the crawl engine for persistence.
 */
interface PageSink
{
    public function save(PageResponse $response, ParsedPage $page, int $depth): void;

    public function saveError(PageResponse $response, int $depth, string $errorCode): void;
}
