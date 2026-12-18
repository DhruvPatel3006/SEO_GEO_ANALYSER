<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Persistence;

use OptimAI\Domain\User\UserRepositoryInterface;
use PDO;

/**
 * PDO implementation of the user repository. All queries are parameterized.
 */
final class UserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);

        return $stmt->fetch() ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function create(string $email, string $passwordHash, string $name, string $role = 'user'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (email, password_hash, name, role, status) VALUES (?, ?, ?, ?, ?)',
        );
        $stmt->execute([$email, $passwordHash, $name, $role, 'active']);

        return (int) $this->db->lastInsertId();
    }

    public function touchLogin(int $id): void
    {
        $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$id]);
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function updateRoleStatus(int $id, ?string $role, ?string $status): void
    {
        $sets = [];
        $params = [];
        if ($role !== null) {
            $sets[] = 'role = ?';
            $params[] = $role;
        }
        if ($status !== null) {
            $sets[] = 'status = ?';
            $params[] = $status;
        }
        if ($sets === []) {
            return;
        }
        $params[] = $id;
        $this->db->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }

    public function countByRole(string $role): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $stmt->execute([$role]);

        return (int) $stmt->fetchColumn();
    }

    public function paginate(int $page, int $perPage, ?string $query = null): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = '1 = 1';
        $params = [];
        if ($query !== null && trim($query) !== '') {
            $where = '(email LIKE ? OR name LIKE ?)';
            $like = '%' . trim($query) . '%';
            $params = [$like, $like];
        }

        $count = $this->db->prepare("SELECT COUNT(*) FROM users WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT id, email, name, role, status, last_login_at, created_at
             FROM users WHERE {$where}
             ORDER BY created_at DESC, id DESC
             LIMIT ? OFFSET ?",
        );
        $stmt->execute([...$params, $perPage, $offset]);

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }
}
