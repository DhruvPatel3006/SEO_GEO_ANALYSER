<?php

declare(strict_types=1);

namespace OptimAI\Domain\Discovery;

use OptimAI\Core\CrawlConfig;
use OptimAI\Core\FetcherInterface;
use OptimAI\Core\PageResponse;
use OptimAI\Domain\Crawl\RobotsPolicy;

/**
 * Discovers URLs from sitemaps: robots.txt Sitemap directives first, then the
 * conventional /sitemap.xml. Recurses through sitemap indexes with depth, URL
 * and byte limits, supports gzip, and disables XML external entities.
 */
final class SitemapDiscoverer
{
    public function __construct(
        private readonly FetcherInterface $fetcher,
        private readonly CrawlConfig $config,
        private readonly int $maxUrls = 50000,
        private readonly int $maxDepth = 3,
        private readonly int $maxBytes = 52428800,
    ) {
    }

    /** @return list<string> */
    public function discover(string $baseUrl, ?RobotsPolicy $robots = null): array
    {
        $sources = $robots?->sitemaps() ?? [];
        if ($sources === []) {
            $sources = [rtrim($baseUrl, '/') . '/sitemap.xml'];
        }

        $seen = [];
        $urls = [];
        foreach ($sources as $source) {
            if (count($urls) >= $this->maxUrls) {
                break;
            }
            $this->read($source, 0, $seen, $urls);
        }

        return array_values(array_unique($urls));
    }

    /**
     * @param array<string, true> $seen
     * @param list<string> $urls
     */
    private function read(string $url, int $depth, array &$seen, array &$urls): void
    {
        if ($depth > $this->maxDepth || isset($seen[$url]) || count($urls) >= $this->maxUrls) {
            return;
        }
        $seen[$url] = true;

        try {
            $response = $this->fetcher->fetch($url, $this->config);
        } catch (\Throwable) {
            return;
        }

        if (!$response->isSuccess() || $response->html === '' || $response->sizeBytes > $this->maxBytes) {
            return;
        }

        $content = $this->decompress($response);
        if ($content === '') {
            return;
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();

        if ($xml === false) {
            return;
        }

        if ($xml->getName() === 'sitemapindex') {
            foreach ($xml->sitemap as $sitemap) {
                $this->read(trim((string) $sitemap->loc), $depth + 1, $seen, $urls);
                if (count($urls) >= $this->maxUrls) {
                    return;
                }
            }

            return;
        }

        if ($xml->getName() === 'urlset') {
            foreach ($xml->url as $entry) {
                $loc = trim((string) $entry->loc);
                if ($loc === '' || filter_var($loc, FILTER_VALIDATE_URL) === false) {
                    continue;
                }
                $scheme = strtolower((string) parse_url($loc, PHP_URL_SCHEME));
                if (!in_array($scheme, ['http', 'https'], true)) {
                    continue;
                }
                $urls[] = $loc;
                if (count($urls) >= $this->maxUrls) {
                    return;
                }
            }
        }
    }

    private function decompress(PageResponse $response): string
    {
        $content = $response->html;
        $encoding = strtolower((string) ($response->headers['content-encoding'] ?? ''));

        if (str_starts_with($content, "\x1f\x8b") || str_contains($encoding, 'gzip')) {
            $decoded = @gzdecode($content);

            return $decoded === false ? '' : $decoded;
        }

        return $content;
    }
}
