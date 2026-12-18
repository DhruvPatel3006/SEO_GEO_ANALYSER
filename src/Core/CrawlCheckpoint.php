<?php
declare(strict_types=1);

namespace OptimAI\Core;

use PDO;

/**
 * CrawlCheckpoint
 * 
 * Handles reading and writing crawl state (visited URLs, queue)
 * and saving parsed page data to the `crawl_jobs` and `crawl_pages` tables.
 */
class CrawlCheckpoint
{
    private PDO $db;

    public function __construct()
    {
        $this->db = getDB();
    }

    /**
     * Initializes a new crawl job in the database.
     *
     * @param int|null $queueJobId jobs.id when the crawl runs inside a queue worker
     */
    public function createJob(string $jobId, string $targetUrl, string $baseUrl, string $domain, ?int $queueJobId = null): void
    {
        if ($queueJobId !== null) {
            $stmt = $this->db->prepare("
                INSERT INTO crawl_jobs (id, job_id, target_url, base_url, domain, status)
                VALUES (?, ?, ?, ?, ?, 'running')
            ");
            $stmt->execute([$jobId, $queueJobId, $targetUrl, $baseUrl, $domain]);

            return;
        }

        $stmt = $this->db->prepare("
            INSERT INTO crawl_jobs (id, target_url, base_url, domain, status)
            VALUES (?, ?, ?, ?, 'running')
        ");
        $stmt->execute([$jobId, $targetUrl, $baseUrl, $domain]);
    }

    /**
     * Updates the checkpoint state for an ongoing crawl job.
     */
    public function updateCheckpoint(
        string $jobId,
        int $pagesCrawled,
        int $pagesQueued,
        int $pagesErrored,
        int $maxDepthReached,
        float $totalTimeSeconds,
        array $visitedUrls,
        array $queueState,
        array $errors
    ): void {
        $stmt = $this->db->prepare("
            UPDATE crawl_jobs
            SET pages_crawled = ?,
                pages_queued = ?,
                pages_errored = ?,
                max_depth_reached = ?,
                total_time_seconds = ?,
                visited_urls_json = ?,
                queue_state_json = ?,
                errors_json = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        $stmt->execute([
            $pagesCrawled,
            $pagesQueued,
            $pagesErrored,
            $maxDepthReached,
            $totalTimeSeconds,
            json_encode($visitedUrls, JSON_UNESCAPED_SLASHES),
            json_encode($queueState, JSON_UNESCAPED_SLASHES),
            json_encode($errors, JSON_UNESCAPED_SLASHES),
            $jobId
        ]);
    }

    /**
     * Marks a crawl job as completed, errored, or paused.
     *
     * @param array<string, string> $errors URL => error message
     */
    public function finalizeJob(
        string $jobId,
        string $status,
        string $stopReason,
        float $totalTimeSeconds,
        int $pagesCrawled = 0,
        int $pagesErrored = 0,
        array $errors = []
    ): void {
        $stmt = $this->db->prepare("
            UPDATE crawl_jobs
            SET status = ?,
                stop_reason = ?,
                total_time_seconds = ?,
                pages_crawled = ?,
                pages_errored = ?,
                errors_json = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            $status,
            $stopReason,
            $totalTimeSeconds,
            $pagesCrawled,
            $pagesErrored,
            $errors === [] ? null : json_encode($errors, JSON_UNESCAPED_SLASHES),
            $jobId,
        ]);
    }

    /**
     * Saves a successfully fetched and parsed page to the crawl_pages table.
     */
    public function savePage(
        string $jobId,
        PageResponse $response,
        array $parsed,
        int $depth,
        bool $retainHtml
    ): void {
        $stmt = $this->db->prepare("
            INSERT INTO crawl_pages (
                crawl_job_id, url, final_url, status_code, depth, 
                response_time_ms, size_bytes, is_html, 
                title, description, canonical, parsed_json, raw_html
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $isHtml = $response->isHtml() ? 1 : 0;
        $title = mb_substr($parsed['title'] ?? '', 0, 500);
        $description = $parsed['description'] ?? null;
        $canonical = $parsed['canonical'] ?? null;

        $stmt->execute([
            $jobId,
            $response->url,
            $response->finalUrl,
            $response->statusCode,
            $depth,
            $response->responseTimeMs,
            $response->sizeBytes,
            $isHtml,
            $title,
            $description,
            $canonical,
            json_encode($parsed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $retainHtml ? $response->html : null
        ]);
    }

    /**
     * Loads a crawl job's checkpoint state. Returns null if not found.
     */
    public function loadCheckpoint(string $jobId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM crawl_jobs WHERE id = ?");
        $stmt->execute([$jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return [
            'id' => $row['id'],
            'target_url' => $row['target_url'],
            'base_url' => $row['base_url'],
            'domain' => $row['domain'],
            'status' => $row['status'],
            'pages_crawled' => (int) $row['pages_crawled'],
            'pages_queued' => (int) $row['pages_queued'],
            'pages_errored' => (int) $row['pages_errored'],
            'max_depth_reached' => (int) $row['max_depth_reached'],
            'total_time_seconds' => (float) $row['total_time_seconds'],
            'stop_reason' => $row['stop_reason'],
            'visited_urls' => json_decode($row['visited_urls_json'] ?? '[]', true) ?: [],
            'queue_state' => json_decode($row['queue_state_json'] ?? '[]', true) ?: [],
            'errors' => json_decode($row['errors_json'] ?? '{}', true) ?: []
        ];
    }
}
