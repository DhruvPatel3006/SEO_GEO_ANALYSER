<?php

declare(strict_types=1);

namespace OptimAI\Tests\Integration;

use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Persistence\FrontierRepository;
use OptimAI\Support\Config;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class FrontierRepositoryTest extends TestCase
{
    private PDO $db;
    private string $crawlJobId;

    protected function setUp(): void
    {
        $defaults = require dirname(__DIR__, 2) . '/config/defaults.php';
        $defaults['app']['env'] = 'testing';
        $defaults['app']['url'] = 'http://localhost';
        $defaults['db']['host'] = getenv('DB_HOST') ?: '127.0.0.1';
        $defaults['db']['port'] = (int) (getenv('DB_PORT') ?: 3306);
        $defaults['db']['name'] = getenv('DB_NAME') ?: 'seo_geo_test';
        $defaults['db']['user'] = getenv('DB_USER') ?: 'root';
        $defaults['db']['pass'] = getenv('DB_PASS') ?: '';

        try {
            $this->db = Connection::create(Config::fromArray($defaults));
            $this->db->query('SELECT 1 FROM crawl_frontier LIMIT 1');
        } catch (PDOException $e) {
            self::markTestSkipped('Database unavailable or not migrated: ' . $e->getMessage());
        }

        $this->crawlJobId = 'test_' . bin2hex(random_bytes(8));
        $this->db->prepare(
            "INSERT INTO crawl_jobs (id, target_url, base_url, domain, status) VALUES (?, ?, ?, ?, 'running')",
        )->execute([$this->crawlJobId, 'https://example.com/', 'https://example.com', 'example.com']);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && isset($this->crawlJobId)) {
            $this->db->prepare('DELETE FROM crawl_jobs WHERE id = ?')->execute([$this->crawlJobId]);
        }
    }

    public function testSeedDeduplicatesCanonicalUrls(): void
    {
        $frontier = new FrontierRepository($this->db);

        self::assertTrue($frontier->seed($this->crawlJobId, 'https://example.com/a?utm_source=x', 0));
        self::assertFalse($frontier->seed($this->crawlJobId, 'https://example.com/a/', 1), 'same canonical URL');
        self::assertSame(1, $frontier->stats($this->crawlJobId)['queued']);
    }

    public function testClaimMarksInflightAndReturnsPriorityOrder(): void
    {
        $frontier = new FrontierRepository($this->db);
        $frontier->seed($this->crawlJobId, 'https://example.com/low', 2, 9);
        $frontier->seed($this->crawlJobId, 'https://example.com/high', 0, 1);

        $claimed = $frontier->claimNext($this->crawlJobId, 2);

        self::assertCount(2, $claimed);
        self::assertSame('https://example.com/high', $claimed[0]['url']);
        self::assertSame(1, $claimed[0]['attempts']);
        self::assertSame(0, $frontier->stats($this->crawlJobId)['queued']);
        self::assertSame(2, $frontier->stats($this->crawlJobId)['inflight']);
    }

    public function testResumeRequeuesInflightAndReconstructsVisited(): void
    {
        $frontier = new FrontierRepository($this->db);
        $frontier->seed($this->crawlJobId, 'https://example.com/one', 0);
        $frontier->seed($this->crawlJobId, 'https://example.com/two', 1);
        $claimed = $frontier->claimNext($this->crawlJobId, 2);
        self::assertCount(2, $claimed);

        $frontier->markDone($this->crawlJobId, $claimed[0]['url_key']);

        // Persisted page (e.g. non-HTML response) also counts as visited.
        $this->db->prepare(
            'INSERT INTO crawl_pages (crawl_job_id, url_key, url, final_url, status_code, depth, is_html)
             VALUES (?, ?, ?, ?, 200, 1, 0)',
        )->execute([$this->crawlJobId, FrontierRepository::keyFor('https://example.com/pdf'), 'https://example.com/pdf', 'https://example.com/pdf']);

        self::assertSame(1, $frontier->requeueInflight($this->crawlJobId));
        self::assertSame(1, $frontier->stats($this->crawlJobId)['queued']);

        $visited = $frontier->visitedKeys($this->crawlJobId);
        self::assertCount(2, $visited);
        self::assertArrayHasKey($claimed[0]['url_key'], $visited);
        self::assertArrayHasKey(FrontierRepository::keyFor('https://example.com/pdf'), $visited);
    }

    public function testExhaustedInflightRowsFailInsteadOfRequeueing(): void
    {
        $frontier = new FrontierRepository($this->db);
        $frontier->seed($this->crawlJobId, 'https://example.com/flaky', 0);
        $frontier->claimNext($this->crawlJobId, 1);

        $this->db->prepare(
            'UPDATE crawl_frontier SET attempts = ? WHERE crawl_job_id = ?',
        )->execute([FrontierRepository::MAX_ATTEMPTS, $this->crawlJobId]);

        self::assertSame(0, $frontier->requeueInflight($this->crawlJobId));
        self::assertSame(1, $frontier->stats($this->crawlJobId)['failed']);
    }
}
