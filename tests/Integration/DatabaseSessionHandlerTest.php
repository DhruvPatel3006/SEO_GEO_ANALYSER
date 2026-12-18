<?php

declare(strict_types=1);

namespace OptimAI\Tests\Integration;

use OptimAI\Infrastructure\Session\DatabaseSessionHandler;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a migrated MySQL database (CI does this automatically).
 * Skips when no database is reachable or migrations were not applied.
 */
final class DatabaseSessionHandlerTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $name = getenv('DB_NAME') ?: 'seo_geo_test';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';

        try {
            $this->db = new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
            );
            $this->db->query('SELECT 1 FROM sessions LIMIT 1');
        } catch (PDOException $e) {
            self::markTestSkipped('Database unavailable or not migrated: ' . $e->getMessage());
        }
    }

    public function testReadCreatesRowAndHoldsLockUntilWrite(): void
    {
        $handler = new DatabaseSessionHandler($this->db);
        $id = bin2hex(random_bytes(16));

        self::assertSame('', $handler->read($id));
        self::assertTrue($this->db->inTransaction());

        self::assertTrue($handler->write($id, 'payload-1'));
        self::assertFalse($this->db->inTransaction());
        self::assertTrue($handler->validateId($id));
    }

    public function testWritePersistsDataAndDestroyRemovesRow(): void
    {
        $handler = new DatabaseSessionHandler($this->db);
        $id = bin2hex(random_bytes(16));

        $handler->read($id);
        $handler->write($id, 'payload-2');

        $stmt = $this->db->prepare('SELECT data FROM sessions WHERE id = ?');
        $stmt->execute([$id]);
        self::assertSame('payload-2', $stmt->fetchColumn());

        $handler->read($id);
        $handler->destroy($id);
        self::assertFalse($handler->validateId($id));
    }

    public function testGcRemovesExpiredRows(): void
    {
        $id = bin2hex(random_bytes(16));
        $this->db->prepare('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)')
            ->execute([$id, '', 0]);

        $handler = new DatabaseSessionHandler($this->db);
        self::assertGreaterThanOrEqual(1, $handler->gc(3600));

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM sessions WHERE id = ?');
        $stmt->execute([$id]);
        self::assertSame(0, (int) $stmt->fetchColumn());
    }
}
