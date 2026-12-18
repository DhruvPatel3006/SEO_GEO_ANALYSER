<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

use OptimAI\Core\CrawlConfig;

/**
 * Crawl engine v4 orchestration (blueprint 5.2).
 *
 * Responsibilities: budget enforcement (pages, depth, time, queue), robots
 * compliance, SSRF validation per fetch, canonical deduplication, redirect
 * normalization, politeness delay, link filtering, and persistence through
 * the injected frontier and sink. It performs no SQL and no HTTP itself.
 */
final class CrawlEngineV4
{
    private float $lastFetchAt = 0.0;

    public function __construct(
        private readonly PinnedFetcherInterface $fetcher,
        private readonly SsrfGuard $ssrf,
        private readonly HtmlParser $parser,
        private readonly FrontierStore $frontier,
        private readonly PageSink $sink,
        private readonly CrawlPolicy $policy,
        private readonly CrawlConfig $fetchConfig = new CrawlConfig(),
    ) {
    }

    public function crawl(string $seedUrl): CrawlReport
    {
        $started = microtime(true);
        $errors = [];
        $indexed = 0;
        $errored = 0;
        $skipped = 0;
        $dropped = 0;
        $fetches = 0;
        $stopReason = 'complete';

        $seed = UrlCanonicalizer::canonicalize($seedUrl);
        try {
            $this->ssrf->validate($seed);
        } catch (SsrfViolation) {
            return new CrawlReport($seed, 'error', 0, 1, 0, 0, 0, 0.0, [$seed => 'SSRF_BLOCKED']);
        }

        $robots = $this->loadRobots($this->origin($seed));
        $seedDomain = $this->domain($seed);
        $deadline = $this->policy->maxSeconds > 0
            ? $started + $this->policy->maxSeconds
            : PHP_FLOAT_MAX;

        $this->frontier->seed($seed, 0, 0);
        /** @var array<string, true> $analyzed */
        $analyzed = [];

        while (true) {
            if (microtime(true) >= $deadline) {
                $stopReason = 'time_limit';
                break;
            }
            if ($indexed >= $this->policy->maxPages) {
                $stopReason = 'page_limit';
                break;
            }

            $items = $this->frontier->claimNext(1);
            if ($items === []) {
                break;
            }
            $item = $items[0];

            if (!$this->robotsAllows($robots, $item->url)) {
                $this->frontier->markDone($item->urlKey);
                $skipped++;
                continue;
            }

            try {
                $target = $this->ssrf->validate($item->url);
            } catch (SsrfViolation) {
                $this->frontier->markFailed($item->urlKey, 'SSRF_BLOCKED');
                $errors[$item->url] = 'SSRF_BLOCKED';
                $errored++;
                continue;
            }

            $this->throttle();
            $fetches++;
            $response = $this->fetcher->fetchPinned($item->url, $target, $this->fetchConfig);

            if ($response->error !== '' || $response->statusCode === 0) {
                $this->frontier->markFailed($item->urlKey, 'FETCH_ERROR');
                $errors[$item->url] = 'FETCH_ERROR';
                $errored++;
                continue;
            }
            if ($response->statusCode >= 400) {
                $this->frontier->markFailed($item->urlKey, 'HTTP_' . $response->statusCode);
                $errors[$item->url] = 'HTTP_' . $response->statusCode;
                $errored++;
                continue;
            }

            $finalUrl = UrlCanonicalizer::canonicalize(
                $response->finalUrl !== '' ? $response->finalUrl : $item->url,
            );
            $finalKey = UrlKey::for($finalUrl);
            $this->frontier->markDone($item->urlKey);

            if ($finalKey !== $item->urlKey) {
                if (!$this->isInternal($finalUrl, $seedDomain)) {
                    $skipped++;
                    continue;
                }
                $this->frontier->markSeen($finalUrl);
            }

            if (isset($analyzed[$finalKey])) {
                $skipped++;
                continue;
            }
            $analyzed[$finalKey] = true;

            if (!$response->isHtml()) {
                $this->sink->saveError($response, $item->depth, 'NOT_HTML');
                $skipped++;
                continue;
            }
            if ($response->sizeBytes > $this->policy->maxBytes) {
                $this->sink->saveError($response, $item->depth, 'TOO_LARGE');
                $skipped++;
                continue;
            }

            $page = $this->parser->parse($response->html, $finalUrl);
            $this->sink->save($response, $page, $item->depth);
            $indexed++;

            if ($item->depth >= $this->policy->maxDepth || $page->isNofollow()) {
                continue;
            }

            foreach ($page->links as $link) {
                $href = $link['href'];
                if (in_array('nofollow', $link['rel'], true)) {
                    continue;
                }
                if (!$this->isInternal($href, $seedDomain)) {
                    continue;
                }
                if ($this->isBlocklisted($href)) {
                    continue;
                }
                if (!$this->robotsAllows($robots, $href)) {
                    continue;
                }
                $stats = $this->frontier->stats();
                if ($stats['queued'] + $stats['inflight'] >= $this->policy->maxQueue) {
                    $dropped++;
                    continue;
                }
                $this->frontier->seed($href, $item->depth + 1, 5);
            }
        }

        return new CrawlReport(
            $seed,
            $stopReason,
            $indexed,
            $errored,
            $skipped,
            $dropped,
            $fetches,
            microtime(true) - $started,
            $errors,
        );
    }

    private function loadRobots(string $origin): RobotsPolicy
    {
        $url = $origin . '/robots.txt';
        try {
            $target = $this->ssrf->validate($url);
        } catch (SsrfViolation) {
            return RobotsPolicy::allowAll();
        }

        $response = $this->fetcher->fetchPinned($url, $target, $this->fetchConfig);

        if ($response->statusCode === 200) {
            return RobotsPolicy::parse($response->html);
        }
        if (in_array($response->statusCode, [401, 403], true)) {
            return RobotsPolicy::disallowAll();
        }

        return RobotsPolicy::allowAll();
    }

    private function robotsAllows(RobotsPolicy $robots, string $url): bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $query = parse_url($url, PHP_URL_QUERY);

        return $robots->isAllowed(
            $path . (is_string($query) && $query !== '' ? '?' . $query : ''),
            $this->policy->userAgent,
        );
    }

    private function isInternal(string $url, string $seedDomain): bool
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        if ($host === '') {
            return false;
        }
        $candidate = (string) preg_replace('/^www\./i', '', $host);
        $base = (string) preg_replace('/^www\./i', '', $seedDomain);

        $internal = $candidate === $base
            || ($this->policy->includeSubdomains && str_ends_with($candidate, '.' . $base));
        if (!$internal) {
            return false;
        }
        if ($this->policy->includeRegex !== null && @preg_match($this->policy->includeRegex, $url) !== 1) {
            return false;
        }
        if ($this->policy->excludeRegex !== null && @preg_match($this->policy->excludeRegex, $url) === 1) {
            return false;
        }

        return true;
    }

    private function isBlocklisted(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $extension !== '' && in_array('.' . $extension, $this->policy->blockedExtensions, true);
    }

    private function throttle(): void
    {
        $delay = $this->policy->delayMs;
        if ($delay > 0 && $this->lastFetchAt > 0.0) {
            $elapsedMs = (microtime(true) - $this->lastFetchAt) * 1000;
            if ($elapsedMs < $delay) {
                usleep((int) (($delay - $elapsedMs) * 1000));
            }
        }
        $this->lastFetchAt = microtime(true);
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function domain(string $url): string
    {
        return strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
    }
}
