<?php
declare(strict_types=1);

namespace OptimAI\Core;

/**
 * CrawlConfig — Centralized crawl configuration DTO.
 *
 * Reads defaults from global constants defined in config/config.php.
 * Each property can be overridden per-crawl via constructor or setters.
 */
class CrawlConfig
{
    public int $maxPages;
    public int $maxDepth;
    public int $maxTimeSeconds;
    public int $maxConcurrent;
    public int $requestTimeoutSeconds;
    public int $connectTimeoutSeconds;
    public int $delayBetweenRequestsMs;
    public string $userAgent;
    public bool $useScrapling;
    public string $scraplingServerUrl;
    
    // V3 settings
    public bool $retainHtmlInMemory;
    public array $urlBlocklistExtensions;
    public int $maxQueueSize;
    public int $maxResponseSizeBytes;
    public int $checkpointIntervalPages;
    public int $maxRetries;
    public int $retryBackoffMs;
    public int $maxRedirects;
    public ?int $jobId;
    /** @var callable|null function(array $stats): void */
    public $onProgress = null;

    public function __construct(
        ?int $maxPages = null,
        ?int $maxDepth = null,
        ?int $maxTimeSeconds = null,
        ?int $maxConcurrent = null,
        ?int $requestTimeoutSeconds = null,
        ?int $connectTimeoutSeconds = null,
        ?int $delayBetweenRequestsMs = null,
        ?string $userAgent = null,
        ?bool $useScrapling = null,
        ?string $scraplingServerUrl = null,
        ?bool $retainHtmlInMemory = null,
        ?array $urlBlocklistExtensions = null,
        ?int $maxQueueSize = null,
        ?int $maxResponseSizeBytes = null,
        ?int $checkpointIntervalPages = null,
        ?int $maxRetries = null,
        ?int $retryBackoffMs = null,
        ?int $maxRedirects = null,
        ?int $jobId = null,
        ?callable $onProgress = null
    ) {
        $this->maxPages              = $maxPages ?? (defined('CRAWL_MAX_PAGES') ? CRAWL_MAX_PAGES : 6000);
        $this->maxDepth              = $maxDepth ?? (defined('CRAWL_MAX_DEPTH') ? CRAWL_MAX_DEPTH : 10);
        $this->maxTimeSeconds        = $maxTimeSeconds ?? (defined('CRAWL_MAX_TIME') ? CRAWL_MAX_TIME : 3600);
        $this->maxConcurrent         = $maxConcurrent ?? (defined('CRAWL_MAX_CONCURRENT') ? CRAWL_MAX_CONCURRENT : 10);
        $this->requestTimeoutSeconds = $requestTimeoutSeconds ?? (defined('CRAWL_REQUEST_TIMEOUT') ? CRAWL_REQUEST_TIMEOUT : 15);
        $this->connectTimeoutSeconds = $connectTimeoutSeconds ?? (defined('CRAWL_CONNECT_TIMEOUT') ? CRAWL_CONNECT_TIMEOUT : 5);
        $this->delayBetweenRequestsMs = $delayBetweenRequestsMs ?? (defined('CRAWL_DELAY_MS') ? CRAWL_DELAY_MS : 200);
        $this->userAgent             = $userAgent ?? (defined('CRAWL_USER_AGENT') ? CRAWL_USER_AGENT : 'OptimAIBot/3.0');
        $this->useScrapling          = $useScrapling ?? (defined('SCRAPLING_ENABLED') ? SCRAPLING_ENABLED : false);
        $this->scraplingServerUrl    = $scraplingServerUrl ?? (defined('SCRAPLING_SERVER_URL') ? SCRAPLING_SERVER_URL : 'http://127.0.0.1:8199');

        // V3 defaults
        $this->retainHtmlInMemory    = $retainHtmlInMemory ?? false;
        $this->urlBlocklistExtensions = $urlBlocklistExtensions ?? ['.pdf', '.jpg', '.jpeg', '.png', '.gif', '.svg', '.webp', '.css', '.js', '.zip', '.mp4', '.mp3', '.woff', '.woff2', '.ico', '.xml'];
        $this->maxQueueSize          = $maxQueueSize ?? ($this->maxPages * 5);
        $this->maxResponseSizeBytes  = $maxResponseSizeBytes ?? (5 * 1024 * 1024); // 5MB
        $this->checkpointIntervalPages = $checkpointIntervalPages ?? 50;
        $this->maxRetries            = $maxRetries ?? 2;
        $this->retryBackoffMs        = $retryBackoffMs ?? 500;
        $this->maxRedirects          = $maxRedirects ?? 5;
        $this->jobId                 = $jobId;
        $this->onProgress            = $onProgress;
        
        // Cap maxPages to prevent runaway crawls
        if ($this->maxPages > 6000) {
            $this->maxPages = 6000;
        }
    }
}
