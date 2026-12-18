<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\FetcherInterface;
use OptimAI\Core\PageResponse;
use OptimAI\Domain\Crawl\RobotsPolicy;
use OptimAI\Domain\Discovery\SitemapDiscoverer;
use PHPUnit\Framework\TestCase;

final class SitemapDiscovererTest extends TestCase
{
    private function response(string $url, int $status, string $body, array $headers = []): PageResponse
    {
        return new PageResponse(
            url: $url,
            finalUrl: $url,
            statusCode: $status,
            html: $body,
            headers: $headers,
            sizeBytes: strlen($body),
        );
    }

    /** @param array<string, PageResponse> $responses */
    private function discoverer(array $responses, int $maxUrls = 50000, int $maxDepth = 3): SitemapDiscoverer
    {
        return new SitemapDiscoverer(
            new FakeSitemapFetcher($responses),
            new CrawlConfig(maxPages: 10),
            maxUrls: $maxUrls,
            maxDepth: $maxDepth,
        );
    }

    public function testReadsSimpleUrlset(): void
    {
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response(
                'https://example.com/sitemap.xml',
                200,
                '<?xml version="1.0"?><urlset><url><loc>https://example.com/a</loc></url><url><loc>https://example.com/b</loc></url></urlset>',
            ),
        ]);

        self::assertSame(['https://example.com/a', 'https://example.com/b'], $d->discover('https://example.com'));
    }

    public function testRecursesIntoIndexAndUsesRobotsSources(): void
    {
        $d = $this->discoverer([
            'https://example.com/robots-sitemap.xml' => $this->response(
                'https://example.com/robots-sitemap.xml',
                200,
                '<?xml version="1.0"?><sitemapindex><sitemap><loc>https://example.com/child.xml</loc></sitemap></sitemapindex>',
            ),
            'https://example.com/child.xml' => $this->response(
                'https://example.com/child.xml',
                200,
                '<?xml version="1.0"?><urlset><url><loc>https://example.com/child-page</loc></url></urlset>',
            ),
            // /sitemap.xml should NOT be fetched when robots lists one:
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 500, ''),
        ]);
        $robots = RobotsPolicy::parse("User-agent: *\nDisallow:\nSitemap: https://example.com/robots-sitemap.xml");

        self::assertSame(['https://example.com/child-page'], $d->discover('https://example.com', $robots));
    }

    public function testGzipSitemap(): void
    {
        $xml = '<?xml version="1.0"?><urlset><url><loc>https://example.com/gz</loc></url></urlset>';
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 200, gzencode($xml), ['content-encoding' => 'gzip']),
        ]);

        self::assertSame(['https://example.com/gz'], $d->discover('https://example.com'));
    }

    public function testInvalidXmlIsIgnored(): void
    {
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response('https://example.com/sitemap.xml', 200, '<urlset><url>'),
        ]);

        self::assertSame([], $d->discover('https://example.com'));
    }

    public function testDepthLimitStopsRecursion(): void
    {
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response(
                'https://example.com/sitemap.xml',
                200,
                '<?xml version="1.0"?><sitemapindex><sitemap><loc>https://example.com/l1.xml</loc></sitemap></sitemapindex>',
            ),
            'https://example.com/l1.xml' => $this->response(
                'https://example.com/l1.xml',
                200,
                '<?xml version="1.0"?><sitemapindex><sitemap><loc>https://example.com/l2.xml</loc></sitemap></sitemapindex>',
            ),
            'https://example.com/l2.xml' => $this->response(
                'https://example.com/l2.xml',
                200,
                '<?xml version="1.0"?><urlset><url><loc>https://example.com/too-deep</loc></url></urlset>',
            ),
        ], maxDepth: 1);

        self::assertSame([], $d->discover('https://example.com'));
    }

    public function testMaxUrlsCap(): void
    {
        $entries = '';
        for ($i = 0; $i < 10; $i++) {
            $entries .= "<url><loc>https://example.com/p{$i}</loc></url>";
        }
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response(
                'https://example.com/sitemap.xml',
                200,
                '<?xml version="1.0"?><urlset>' . $entries . '</urlset>',
            ),
        ], maxUrls: 3);

        self::assertCount(3, $d->discover('https://example.com'));
    }

    public function testNonHttpAndInvalidUrlsAreFiltered(): void
    {
        $d = $this->discoverer([
            'https://example.com/sitemap.xml' => $this->response(
                'https://example.com/sitemap.xml',
                200,
                '<?xml version="1.0"?><urlset><url><loc>ftp://example.com/x</loc></url><url><loc>not a url</loc></url><url><loc>https://example.com/ok</loc></url></urlset>',
            ),
        ]);

        self::assertSame(['https://example.com/ok'], $d->discover('https://example.com'));
    }
}

final class FakeSitemapFetcher implements FetcherInterface
{
    /** @param array<string, PageResponse> $responses */
    public function __construct(private readonly array $responses)
    {
    }

    public function fetch(string $url, CrawlConfig $config): PageResponse
    {
        return $this->responses[$url] ?? new PageResponse(url: $url, statusCode: 404);
    }

    public function fetchPool(iterable $urls, CrawlConfig $config, callable $onComplete): void
    {
        foreach ($urls as $url) {
            $target = is_array($url) ? (string) $url['url'] : (string) $url;
            $onComplete($this->fetch($target, $config));
        }
    }
}
