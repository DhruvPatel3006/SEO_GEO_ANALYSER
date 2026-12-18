<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Persistence;

use PDO;

/**
 * Website lookups scoped to their owning user. Every query joins projects so
 * a resource is never reachable by guessing an id.
 */
final class WebsiteRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findForUser(int $websiteId, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT w.*, p.user_id AS owner_user_id, p.name AS project_name
               FROM websites w
               JOIN projects p ON p.id = w.project_id
              WHERE w.id = ? AND p.user_id = ?
                AND w.deleted_at IS NULL AND p.deleted_at IS NULL
              LIMIT 1',
        );
        $stmt->execute([$websiteId, $userId]);

        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function findByProjectForUser(int $projectId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT w.* FROM websites w
               JOIN projects p ON p.id = w.project_id
              WHERE w.project_id = ? AND p.user_id = ?
                AND w.deleted_at IS NULL AND p.deleted_at IS NULL
              ORDER BY w.is_primary DESC, w.created_at ASC',
        );
        $stmt->execute([$projectId, $userId]);

        return $stmt->fetchAll();
    }
}
