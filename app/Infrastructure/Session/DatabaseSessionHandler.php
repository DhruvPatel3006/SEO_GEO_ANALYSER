<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Session;

use PDO;

/**
 * Database-backed PHP session handler with exclusive row locking.
 *
 * read() opens a transaction and locks the session row (SELECT ... FOR UPDATE)
 * until write()/close() commits it. Concurrent requests for the same session
 * are therefore serialized, which is the behavior PHP expects and which shared
 * file volumes across containers cannot guarantee.
 */
final class DatabaseSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->commit();

        return true;
    }

    public function read(string $id): string
    {
        if ($this->db->inTransaction()) {
            $this->db->commit();
        }
        $this->db->beginTransaction();

        $stmt = $this->db->prepare('SELECT data FROM sessions WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if ($row === false) {
            $this->db->prepare('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)')
                ->execute([$id, '', time()]);

            return '';
        }

        return (string) $row['data'];
    }

    public function write(string $id, string $data): bool
    {
        $userId = $_SESSION['user_id'] ?? null;
        $userId = is_int($userId) || (is_string($userId) && ctype_digit($userId)) ? (int) $userId : null;

        $stmt = $this->db->prepare(
            'INSERT INTO sessions (id, user_id, data, last_activity) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), data = VALUES(data), last_activity = VALUES(last_activity)',
        );
        $stmt->execute([$id, $userId, $data, time()]);

        $this->commit();

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
        $this->commit();

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        $stmt = $this->db->prepare('DELETE FROM sessions WHERE last_activity < ? LIMIT 1000');
        $stmt->execute([time() - $max_lifetime]);

        return $stmt->rowCount();
    }

    public function validateId(string $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM sessions WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);

        return (bool) $stmt->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $this->db->prepare('UPDATE sessions SET last_activity = ? WHERE id = ?')->execute([time(), $id]);
        $this->commit();

        return true;
    }

    private function commit(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->commit();
        }
    }
}
