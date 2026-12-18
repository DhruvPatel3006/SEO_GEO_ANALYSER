<?php

declare(strict_types=1);

namespace OptimAI\Http;

use OptimAI\Domain\User\UserRepositoryInterface;

/**
 * Resolves the authenticated user from the session and enforces access.
 */
final class AuthGuard
{
    public function __construct(private readonly UserRepositoryInterface $users)
    {
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            return null;
        }

        $row = $this->users->findById((int) $id);
        if ($row === null || ($row['status'] ?? '') !== 'active') {
            unset($_SESSION['user_id']);

            return null;
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public function requireUser(): array
    {
        $user = $this->user();
        if ($user === null) {
            throw new HttpException(401, 'UNAUTHENTICATED', 'Authentication required.');
        }

        return $user;
    }

    /** @return array<string, mixed> */
    public function requireAdmin(): array
    {
        $user = $this->requireUser();
        if (($user['role'] ?? '') !== 'admin') {
            throw new HttpException(403, 'FORBIDDEN', 'Admin role required.');
        }

        return $user;
    }
}
