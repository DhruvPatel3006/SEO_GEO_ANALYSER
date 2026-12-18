<?php

declare(strict_types=1);

namespace OptimAI\Tests\Integration;

use OptimAI\Domain\Job\DuplicateJobException;
use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Queue\MysqlQueue;
use OptimAI\Support\Config;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Queue semantics against a migrated MySQL database (skips without one).
 */
final class MysqlQueueTest extends TestCase
{
    private PDO $db;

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
            $this->db->query('SELECT 1 FROM jobs LIMIT 1');
        } catch (PDOException $e) {
            self::markTestSkipped('Database unavailable or not migrated: ' . $e->getMessage());
        }
    }

    public function testPushClaimHeartbeatComplete(): void
    {
        $queue = new MysqlQueue($this->db);
        $key = 'test:' . bin2hex(random_bytes(8));
        $id = $queue->push('audit.run', ['website_id' => 1, 'user_id' => 1], $key);

        $job = $queue->claim('worker-test');
        self::assertNotNull($job);
        self::assertSame($id, $job->id);
        self::assertTrue($queue->heartbeat($job->id, 'worker-test'));

        $queue->complete($job->id, 'worker-test', ['audit_id' => 42]);
        $stored = $queue->find($id);
        self::assertSame('succeeded', $stored?->status);
        self::assertSame(42, $stored?->result['audit_id']);
    }

    public function testDuplicateDedupeKeyIsRejected(): void
    {
        $queue = new MysqlQueue($this->db);
        $key = 'test:' . bin2hex(random_bytes(8));
        $queue->push('audit.run', ['website_id' => 1], $key);

        $this->expectException(DuplicateJobException::class);
        $queue->push('audit.run', ['website_id' => 1], $key);
    }

    public function testCancelQueuedJob(): void
    {
        $queue = new MysqlQueue($this->db);
        // User 1 is the system account created by migration 0002.
        $id = $queue->push('audit.run', ['website_id' => 1, 'user_id' => 1], 'test:' . bin2hex(random_bytes(8)));

        self::assertFalse($queue->requestCancel($id, 999), 'only the owner can cancel');
        self::assertTrue($queue->requestCancel($id, 1));

        $job = $queue->find($id);
        self::assertSame('cancelled', $job?->status);
        self::assertTrue($job?->cancelRequested);
    }

    public function testStatsReportsQueuedJobs(): void
    {
        $queue = new MysqlQueue($this->db);
        $queue->push('audit.run', ['website_id' => 1], 'test:' . bin2hex(random_bytes(8)));

        $stats = $queue->stats();
        self::assertGreaterThanOrEqual(1, $stats['queued']);
        self::assertArrayHasKey('oldest_queued_age_seconds', $stats);
    }

    public function testClaimReturnsNullWhenEmpty(): void
    {
        // Drain anything left by other tests first.
        $queue = new MysqlQueue($this->db);
        while ($queue->claim('drain-worker') !== null) {
            // discard
        }

        self::assertNull($queue->claim('worker-empty'));
    }
}
