<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\PageResponse;
use OptimAI\Domain\Crawl\CrawlEngineV4;
use OptimAI\Domain\Crawl\CrawlPolicy;
use OptimAI\Domain\Crawl\HtmlParser;
use OptimAI\Domain\Crawl\SsrfGuard;
use OptimAI\Tests\Support\FakePinnedFetcher;
use OptimAI\Tests\Support\InMemoryFrontierStore;
use OptimAI\Tests\Support\InMemoryPageSink;
use PHPUnit\Framework\TestCase;

final class CrawlEngineV4Test extends TestCase
{
    private function html(string $body, string $head = ''): string
    {
        return '<html><head><title>T</title>' . $head . '</head><body>' . $body . '</body></html>';
    }

    private function page(string $url, string $html, int $status = 200, ?string $finalUrl = null): PageResponse
    {
        return new PageResponse(
            url: $url,
            finalUrl: $finalUrl ?? $url,
            statusCode: $status,
            html: $html,
            headers: ['content-type' => 'text/html'],
            sizeBytes: strlen($html),
        );
    }

    private function robots(string $content = "User-agent: *\nDisallow:"): PageResponse
    {
        return $this->page('https://example.com/robots.txt', $content);
    }

    /**
     * @param array<string, PageResponse> $responses
     * @return array{0: CrawlEngineV4, 1: InMemoryFrontierStore, 2: InMemoryPageSink, 3: FakePinnedFetcher}
     */
    private function engine(array $responses, ?CrawlPolicy $policy = null, ?SsrfGuard $ssrf = null): array
    {
        $frontier = new InMemoryFrontierStore();
        $sink = new InMemoryPageSink();
        $fetcher = new FakePinnedFetcher($responses);
        $ssrf ??= new SsrfGuard(static fn (string $host): array => [['93.184.216.34'], []]);
        $engine = new CrawlEngineV4(
            $fetcher,
            $ssrf,
            new HtmlParser(),
            $frontier,
            $sink,
            $policy ?? new CrawlPolicy(delayMs: 0),
            new CrawlConfig(delayBetweenRequestsMs: 0),
        );

        return [$engine, $frontier, $sink, $fetcher];
    }

    /** @param list<string> $calls */
    private function withoutRobots(array $calls): array
    {
        return array_values(array_filter($calls, static fn (string $u): bool => !str_ends_with($u, '/robots.txt')));
    }

    public function testCrawlsInternalLinksAndIgnoresExternal(): void
    {
        [$engine, $frontier, $sink, $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/a">A</a><a href="/b">B</a><a href="https://external.com/">E</a>')),
            'https://example.com/a'         => $this->page('https://example.com/a', $this->html('<a href="/c">C</a>')),
            'https://example.com/b'         => $this->page('https://example.com/b', $this->html('<p>b</p>')),
            'https://example.com/c'         => $this->page('https://example.com/c', $this->html('<p>c</p>')),
        ]);

        $report = $engine->crawl('https://example.com/');

        self::assertSame('complete', $report->stopReason);
        self::assertSame(4, $report->pagesIndexed);
        self::assertSame(4, count($sink->saved));
        self::assertNotContains('https://external.com/', $fetcher->calls);
        self::assertSame(4, $frontier->stats()['done']);
    }

    public function testRespectsRobotsDisallow(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots("User-agent: *\nDisallow: /private"),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/private/x">X</a><a href="/ok">OK</a>')),
            'https://example.com/ok'         => $this->page('https://example.com/ok', $this->html('<p>ok</p>')),
        ]);

        $report = $engine->crawl('https://example.com/');

        self::assertNotContains('https://example.com/private/x', $fetcher->calls);
        self::assertContains('https://example.com/ok', $fetcher->calls);
        self::assertSame(2, $report->pagesIndexed);
    }

    public function testRespectsMaxDepth(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/a">A</a>')),
            'https://example.com/a'         => $this->page('https://example.com/a', $this->html('<a href="/b">B</a>')),
            'https://example.com/b'         => $this->page('https://example.com/b', $this->html('<p>b</p>')),
        ], new CrawlPolicy(delayMs: 0, maxDepth: 1));

        $report = $engine->crawl('https://example.com/');

        self::assertContains('https://example.com/a', $fetcher->calls);
        self::assertNotContains('https://example.com/b', $fetcher->calls);
        self::assertSame(2, $report->pagesIndexed);
    }

    public function testRespectsMaxPages(): void
    {
        [$engine] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/a">A</a><a href="/b">B</a>')),
            'https://example.com/a'         => $this->page('https://example.com/a', $this->html('<p>a</p>')),
            'https://example.com/b'         => $this->page('https://example.com/b', $this->html('<p>b</p>')),
        ], new CrawlPolicy(delayMs: 0, maxPages: 2));

        $report = $engine->crawl('https://example.com/');

        self::assertSame('page_limit', $report->stopReason);
        self::assertSame(2, $report->pagesIndexed);
    }

    public function testDeduplicatesTrackingAndSlashVariants(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/a">1</a><a href="/a?utm_source=x">2</a><a href="/a/">3</a>')),
            'https://example.com/a'         => $this->page('https://example.com/a', $this->html('<p>a</p>')),
        ]);

        $engine->crawl('https://example.com/');

        $aCalls = array_filter($this->withoutRobots($fetcher->calls), static fn (string $u): bool => str_starts_with($u, 'https://example.com/a'));
        self::assertCount(1, $aCalls);
    }

    public function testMetaNofollowAndLinkNofollowAreNotFollowed(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html(
                '<a href="/nofollow-link" rel="nofollow">N</a>',
                '<meta name="robots" content="nofollow">',
            )),
        ]);

        $engine->crawl('https://example.com/');

        self::assertNotContains('https://example.com/nofollow-link', $fetcher->calls);
    }

    public function testRedirectTargetIsNotFetchedTwice(): void
    {
        [$engine, , $sink, $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/old">O</a><a href="/new">N</a>')),
            'https://example.com/old'       => $this->page('https://example.com/old', $this->html('<p>new</p>'), 200, 'https://example.com/new'),
            'https://example.com/new'       => $this->page('https://example.com/new', $this->html('<p>new</p>')),
        ]);

        $report = $engine->crawl('https://example.com/');

        self::assertSame(2, $report->pagesIndexed);
        self::assertContains('https://example.com/old', $fetcher->calls);
        self::assertNotContains('https://example.com/new', $fetcher->calls);
        self::assertContains('https://example.com/new', $sink->savedUrls());
    }

    public function testBlocksPrivateTargets(): void
    {
        $ssrf = new SsrfGuard(static fn (string $host): array => $host === 'internal.example.com'
            ? [['10.0.0.5'], []]
            : [['93.184.216.34'], []]);
        [$engine, $frontier, , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="http://internal.example.com/x">X</a>')),
        ], null, $ssrf);

        $report = $engine->crawl('https://example.com/');

        self::assertNotContains('http://internal.example.com/x', $fetcher->calls);
        self::assertSame('SSRF_BLOCKED', $report->errors['http://internal.example.com/x'] ?? null);
        self::assertSame(1, $frontier->stats()['failed']);
    }

    public function testSkipsBlocklistedExtensions(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/doc.pdf">PDF</a><a href="/ok">OK</a>')),
            'https://example.com/ok'         => $this->page('https://example.com/ok', $this->html('<p>ok</p>')),
        ]);

        $engine->crawl('https://example.com/');

        self::assertNotContains('https://example.com/doc.pdf', $fetcher->calls);
    }

    public function testRecordsHttpErrors(): void
    {
        [$engine] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/missing">M</a>')),
            'https://example.com/missing'    => $this->page('https://example.com/missing', '', 404),
        ]);

        $report = $engine->crawl('https://example.com/');

        self::assertSame('HTTP_404', $report->errors['https://example.com/missing'] ?? null);
        self::assertSame(1, $report->pagesErrored);
    }

    public function testSubdomainPolicy(): void
    {
        $responses = [
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="https://blog.example.com/post">P</a>')),
            'https://blog.example.com/post'  => $this->page('https://blog.example.com/post', $this->html('<p>post</p>')),
        ];

        [$off] = $this->engine($responses, new CrawlPolicy(delayMs: 0, includeSubdomains: false));
        $off->crawl('https://example.com/');

        [$on, , , $fetcher] = $this->engine($responses, new CrawlPolicy(delayMs: 0, includeSubdomains: true));
        $on->crawl('https://example.com/');

        self::assertContains('https://blog.example.com/post', $fetcher->calls);
    }

    public function testExcludeRegex(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/admin/x">A</a><a href="/ok">OK</a>')),
            'https://example.com/ok'         => $this->page('https://example.com/ok', $this->html('<p>ok</p>')),
        ], new CrawlPolicy(delayMs: 0, excludeRegex: '#/admin/#', includeSubdomains: true));

        $engine->crawl('https://example.com/');

        self::assertNotContains('https://example.com/admin/x', $fetcher->calls);
        self::assertContains('https://example.com/ok', $fetcher->calls);
    }

    public function testTimeLimitStopsTheCrawl(): void
    {
        [$engine, , , $fetcher] = $this->engine([
            'https://example.com/robots.txt' => $this->robots(),
            'https://example.com/'           => $this->page('https://example.com/', $this->html('<a href="/a">A</a>')),
            'https://example.com/a'         => $this->page('https://example.com/a', $this->html('<p>a</p>')),
        ], new CrawlPolicy(delayMs: 0, maxSeconds: 2));
        $fetcher->delayUs = 1_100_000;

        $report = $engine->crawl('https://example.com/');

        self::assertSame('time_limit', $report->stopReason);
        self::assertSame(1, $report->pagesIndexed);
    }
}
