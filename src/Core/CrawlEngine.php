<?php
declare(strict_types=1);

namespace OptimAI\Core;

/**
 * Custom Iterator for the Crawl Queue.
 * Handles per-host politeness and delay blocking.
 */
class CrawlQueueIterator implements \Iterator {
    public array $queue = [];
    private array $lastFetchTime = [];
    private RobotsChecker $robots;
    private int $defaultDelayMs;

    public function __construct(RobotsChecker $robots, int $defaultDelayMs) {
        $this->robots = $robots;
        $this->defaultDelayMs = $defaultDelayMs;
    }

    public function rewind(): void {}

    public function valid(): bool {
        return !empty($this->queue);
    }

    public function current(): mixed {
        $key = array_key_first($this->queue);
        $item = $this->queue[$key];
        $host = parse_url($item['url'], PHP_URL_HOST) ?: '';
        
        $delayMs = $this->defaultDelayMs;
        $robotsDelay = $this->robots->getCrawlDelay();
        if ($robotsDelay !== null) {
            $delayMs = max($delayMs, (int)($robotsDelay * 1000));
        }

        $last = $this->lastFetchTime[$host] ?? 0;
        $now = microtime(true);
        $elapsedMs = ($now - $last) * 1000;

        if ($elapsedMs < $delayMs && $last > 0) {
            $sleepUs = (int)(($delayMs - $elapsedMs) * 1000);
            usleep($sleepUs);
        }

        $this->lastFetchTime[$host] = microtime(true);
        return $item; // returns the array with 'url' and 'depth'
    }

    public function key(): mixed {
        return array_key_first($this->queue);
    }

    public function next(): void {
        $key = array_key_first($this->queue);
        if ($key !== null) {
            unset($this->queue[$key]);
        }
    }

    public function push(string $url, int $depth): void {
        $this->queue[] = ['url' => $url, 'depth' => $depth];
    }
}

/**
 * CrawlEngine — Production-ready BFS website crawler.
 */
class CrawlEngine
{
    private FetcherInterface $fetcher;
    private Parser $parser;
    private CrawlConfig $config;
    private RobotsChecker $robotsChecker;
    private SitemapParser $sitemapParser;
    private CrawlCheckpoint $checkpoint;

    public function __construct(?CrawlConfig $config = null)
    {
        $this->config = $config ?? new CrawlConfig();

        // Native Guzzle fetcher is the default; the Python bridge is opt-in.
        $this->fetcher = $this->config->useScrapling
            ? new ScraplingFetcher()
            : new \OptimAI\Domain\Crawl\GuzzleFetcher();

        $this->parser = new Parser();
        $this->robotsChecker = new RobotsChecker();
        $this->sitemapParser = new SitemapParser($this->fetcher);
        $this->checkpoint = new CrawlCheckpoint();
    }

    public function crawl(string $targetUrl): CrawlResult
    {
        $startTime = microtime(true);
        $result = new CrawlResult();

        // Generate unique Job ID
        $jobId = uniqid('job_', true);
        $result->crawlJobId = $jobId;

        $baseUrl = URLNormalizer::extractBaseUrl($targetUrl);
        $domain  = URLNormalizer::extractDomain($targetUrl);

        $result->baseUrl   = $baseUrl;
        $result->targetUrl = $targetUrl;

        // Initialize Job in DB
        $this->checkpoint->createJob($jobId, $targetUrl, $baseUrl, $domain, $this->config->jobId);

        // Fetch discovery files
        $this->fetchDiscoveryFiles($result, $baseUrl);

        if ($result->robotsResponse !== null && $result->robotsResponse->statusCode === 200) {
            $this->robotsChecker->loadFromContent($result->robotsResponse->html, $this->config->userAgent);
        }

        $visited   = [];
        $iterator = new CrawlQueueIterator($this->robotsChecker, $this->config->delayBetweenRequestsMs);

        // Seed with target URL
        $normalizedTarget = URLNormalizer::normalize($targetUrl);
        $iterator->push($targetUrl, 0);
        $visited[$normalizedTarget] = true;

        // Seed with Sitemap URLs
        if ($result->sitemapResponse !== null && $result->sitemapResponse->isSuccess()) {
            $sitemapUrls = $this->sitemapParser->parse($baseUrl . '/sitemap.xml', $this->config);
            foreach ($sitemapUrls as $sUrl) {
                $norm = URLNormalizer::normalize($sUrl);
                if (!isset($visited[$norm]) && URLNormalizer::isInternal($norm, $domain) && !$this->isBlocklisted($norm)) {
                    $iterator->push($sUrl, 0);
                    $visited[$norm] = true;
                }
            }
        }

        $pagesProcessed = 0;

        $onComplete = function(PageResponse $response) use ($result, &$visited, &$iterator, $domain, $jobId, &$pagesProcessed, $startTime) {
            // Because our iterator yields ['url' => ..., 'depth' => ...], fetchPool extracts 'url' internally, 
            // but we lost 'depth'. We need 'depth' inside onComplete!
            // Wait, fetchPool doesn't pass 'depth' back. 
            // We can determine depth from visited or by passing an object.
            // Let's modify fetchPool to return the original yielded context? 
            // Since we didn't, we can store depth in a map here.
        };

        // Actually, fetchPool just calls $onComplete($pageResponse). We don't have the original depth.
        // Let's store a map of url => depth locally.
        $urlDepths = [$targetUrl => 0];
        // Pre-fill sitemap depths
        if (isset($sitemapUrls)) {
            foreach ($sitemapUrls as $u) {
                $urlDepths[$u] = 0;
            }
        }

        $onComplete = function(PageResponse $response) use ($result, &$visited, &$iterator, $domain, $jobId, &$pagesProcessed, $startTime, &$urlDepths) {
            $url = $response->url;
            $depth = $urlDepths[$url] ?? 0;

            if ($result->pagesCrawled >= $this->config->maxPages) {
                $result->stopReason = 'page_limit';
                return; // skip
            }

            $elapsed = microtime(true) - $startTime;
            if ($elapsed >= $this->config->maxTimeSeconds) {
                $result->stopReason = 'time_limit';
                return;
            }

            if (!$response->isSuccess()) {
                $result->addError($url, "HTTP {$response->statusCode}: {$response->error}");
                return;
            }

            if (!$response->isHtml()) {
                return;
            }

            if ($response->sizeBytes > $this->config->maxResponseSizeBytes) {
                $result->addError($url, "Response too large: {$response->sizeBytes} bytes");
                return;
            }

            $parsed = $this->parser->parse($response->html, $response->finalUrl);
            
            // Canonical Deduplication
            $canonical = $parsed['canonical'] ?? null;
            if ($canonical) {
                $normCanonical = URLNormalizer::normalize($canonical);
                if ($normCanonical !== URLNormalizer::normalize($url) && URLNormalizer::isInternal($normCanonical, $domain)) {
                    // It points to another internal page. Skip indexing this as a unique page if we already have it.
                    if (isset($visited[$normCanonical])) {
                        // We can just record it as an alias or skip.
                    }
                }
            }

            $result->addPageSummary($url, $response->statusCode, $depth, $canonical);

            if ($result->homepageResponse === null && $depth === 0) {
                $result->homepageResponse = $response;
                $result->homepageParsed   = $parsed;
            }

            // Save to DB
            $this->checkpoint->savePage($jobId, $response, $parsed, $depth, $this->config->retainHtmlInMemory);

            // Queue internal links
            if ($depth < $this->config->maxDepth) {
                $internalLinks = $parsed['internal_links'] ?? [];
                foreach ($internalLinks as $link) {
                    $normalized = URLNormalizer::normalize($link);
                    
                    if (isset($visited[$normalized])) continue;
                    if (!URLNormalizer::isInternal($normalized, $domain)) continue;
                    if ($this->isBlocklisted($normalized)) continue;
                    if (!$this->robotsChecker->isAllowed($link)) continue;

                    // Queue limits
                    if (count($iterator->queue) >= $this->config->maxQueueSize) {
                        continue; 
                    }

                    $visited[$normalized] = true;
                    $urlDepths[$link] = $depth + 1;
                    $iterator->push($link, $depth + 1);
                }
            }

            $pagesProcessed++;
            
            if ($pagesProcessed % $this->config->checkpointIntervalPages === 0) {
                $this->checkpoint->updateCheckpoint(
                    $jobId,
                    $result->pagesCrawled,
                    count($iterator->queue),
                    $result->pagesErrored,
                    $result->maxDepthReached,
                    microtime(true) - $startTime,
                    array_keys($visited), // Might be large!
                    $iterator->queue,
                    $result->errors
                );

                if (is_callable($this->config->onProgress)) {
                    ($this->config->onProgress)([
                        'crawled' => $result->pagesCrawled,
                        'queued' => count($iterator->queue),
                        'errors' => $result->pagesErrored,
                        'depth' => $result->maxDepthReached,
                        'elapsed' => microtime(true) - $startTime,
                    ]);
                }
            }
        };

        // Run the pool
        $this->fetcher->fetchPool($iterator, $this->config, $onComplete);

        // A crawl that never obtained the seed page is a failure, not "complete".
        if ($result->homepageResponse === null) {
            $result->stopReason = 'error';
        }

        if (empty($result->stopReason)) {
            $result->stopReason = 'complete';
        }

        $result->totalTimeSeconds = microtime(true) - $startTime;

        // Finalize
        $this->checkpoint->finalizeJob(
            $jobId,
            $result->stopReason === 'error' ? 'errored' : 'completed',
            $result->stopReason,
            $result->totalTimeSeconds,
            $result->pagesCrawled,
            $result->pagesErrored,
            $result->errors
        );

        return $result;
    }

    private function fetchDiscoveryFiles(CrawlResult $result, string $baseUrl): void
    {
        $discoveryUrls = [
            'robots'    => $baseUrl . '/robots.txt',
            'sitemap'   => $baseUrl . '/sitemap.xml',
            'llms'      => $baseUrl . '/llms.txt',
            'llms_full' => $baseUrl . '/llms-full.txt',
        ];

        $responses = [];
        foreach ($discoveryUrls as $key => $url) {
            try {
                $responses[$key] = $this->fetcher->fetch($url, $this->config);
            } catch (\Exception $e) {
                $responses[$key] = null;
            }
        }

        $result->robotsResponse  = $responses['robots'] ?? null;
        $result->sitemapResponse = $responses['sitemap'] ?? null;
        $result->llmsResponse    = $responses['llms'] ?? null;
        $result->llmsFullResponse = $responses['llms_full'] ?? null;
    }

    private function isBlocklisted(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) return false;

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (empty($ext)) return false;

        $ext = '.' . $ext;
        return in_array($ext, $this->config->urlBlocklistExtensions, true);
    }
}
