<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Auth\AuthService;
use OptimAI\Domain\Auth\PasswordHasher;
use OptimAI\Domain\User\UserRepositoryInterface;
use OptimAI\Http\HttpException;
use OptimAI\Http\ValidationException;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->auth = new AuthService($this->users, new PasswordHasher(), true);
    }

    public function testRegistrationDisabledReturns403(): void
    {
        $auth = new AuthService($this->users, new PasswordHasher(), false);

        try {
            $auth->register('a@example.com', 'correct-horse-battery', 'Alice');
            self::fail('Expected HttpException');
        } catch (HttpException $e) {
            self::assertSame(403, $e->status);
            self::assertSame('REGISTRATION_DISABLED', $e->errorCode);
        }
    }

    public function testInvalidEmailReturnsFieldError(): void
    {
        try {
            $this->auth->register('not-an-email', 'correct-horse-battery', 'Alice');
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('email', $e->fields);
        }
    }

    public function testShortPasswordIsRejected(): void
    {
        try {
            $this->auth->register('a@example.com', 'short', 'Alice');
            self::fail('Expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('password', $e->fields);
        }
    }

    public function testDuplicateEmailReturns409(): void
    {
        $this->auth->register('a@example.com', 'correct-horse-battery', 'Alice');

        try {
            $this->auth->register('A@Example.com', 'correct-horse-battery', 'Alice 2');
            self::fail('Expected HttpException');
        } catch (HttpException $e) {
            self::assertSame(409, $e->status);
        }
    }

    public function testRegisterNormalizesEmailAndHidesHash(): void
    {
        $user = $this->auth->register('  Alice@Example.COM ', 'correct-horse-battery', 'Alice');

        self::assertSame('alice@example.com', $user['email']);
        self::assertArrayNotHasKey('password_hash', $user);
    }

    public function testLoginSucceedsWithCorrectPassword(): void
    {
        $created = $this->auth->register('a@example.com', 'correct-horse-battery', 'Alice');
        $logged = $this->auth->attempt('A@EXAMPLE.COM', 'correct-horse-battery');

        self::assertNotNull($logged);
        self::assertSame($created['id'], $logged['id']);
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $this->auth->register('a@example.com', 'correct-horse-battery', 'Alice');

        self::assertNull($this->auth->attempt('a@example.com', 'wrong-password-123'));
    }

    public function testLoginFailsForUnknownEmail(): void
    {
        self::assertNull($this->auth->attempt('nobody@example.com', 'whatever-password'));
    }

    public function testDisabledUserCannotLogin(): void
    {
        $this->auth->register('a@example.com', 'correct-horse-battery', 'Alice');
        $this->users->rows[1]['status'] = 'disabled';

        self::assertNull($this->auth->attempt('a@example.com', 'correct-horse-battery'));
    }
}

final class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    private int $nextId = 1;

    public function findByEmail(string $email): ?array
    {
        foreach ($this->rows as $row) {
            if ($row['email'] === $email) {
                return $row;
            }
        }

        return null;
    }

    public function findById(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function create(string $email, string $passwordHash, string $name, string $role = 'user'): int
    {
        $id = $this->nextId++;
        $this->rows[$id] = [
            'id' => $id, 'email' => $email, 'password_hash' => $passwordHash,
            'name' => $name, 'role' => $role, 'status' => 'active',
        ];

        return $id;
    }

    public function touchLogin(int $id): void
    {
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->rows[$id]['password_hash'] = $hash;
    }

    public function updateRoleStatus(int $id, ?string $role, ?string $status): void
    {
    }

    public function countByRole(string $role): int
    {
        return count(array_filter($this->rows, static fn (array $row): bool => $row['role'] === $role));
    }

    public function paginate(int $page, int $perPage, ?string $query = null): array
    {
        return ['items' => array_values($this->rows), 'total' => count($this->rows)];
    }
}
