<?php

declare(strict_types=1);

namespace OptimAI\Domain\User;

/**
 * Persistence contract for users. Implemented by the PDO repository and
 * faked in unit tests.
 */
interface UserRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array;

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array;

    public function create(string $email, string $passwordHash, string $name, string $role = 'user'): int;

    public function touchLogin(int $id): void;

    public function updatePasswordHash(int $id, string $hash): void;

    public function updateRoleStatus(int $id, ?string $role, ?string $status): void;

    public function countByRole(string $role): int;

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginate(int $page, int $perPage, ?string $query = null): array;
}
