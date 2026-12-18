<?php

declare(strict_types=1);

namespace OptimAI\Tests\Support;

use OptimAI\Core\PageResponse;
use OptimAI\Domain\Crawl\PageSink;
use OptimAI\Domain\Crawl\ParsedPage;

final class InMemoryPageSink implements PageSink
{
    /** @var list<array{url: string, title: ?string, depth: int, status: int}> */
    public array $saved = [];

    /** @var list<array{url: string, code: string, depth: int}> */
    public array $errors = [];

    public function save(PageResponse $response, ParsedPage $page, int $depth): void
    {
        $this->saved[] = [
            'url' => $page->url, 'title' => $page->title, 'depth' => $depth, 'status' => $response->statusCode,
        ];
    }

    public function saveError(PageResponse $response, int $depth, string $errorCode): void
    {
        $this->errors[] = ['url' => $response->url, 'code' => $errorCode, 'depth' => $depth];
    }

    /** @return list<string> */
    public function savedUrls(): array
    {
        return array_column($this->saved, 'url');
    }
}
