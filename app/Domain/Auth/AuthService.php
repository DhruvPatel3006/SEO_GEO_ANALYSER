<?php

declare(strict_types=1);

namespace OptimAI\Domain\Auth;

use OptimAI\Domain\User\UserRepositoryInterface;
use OptimAI\Http\HttpException;
use OptimAI\Http\ValidationException;

/**
 * Authentication rules: registration, credential verification, and the
 * public projection of a user row (never exposes password_hash).
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly PasswordHasher $hasher,
        private readonly bool $registrationEnabled = false,
    ) {
    }

    /**
     * @return array<string, mixed> public user
     */
    public function register(string $email, string $password, string $name): array
    {
        if (!$this->registrationEnabled) {
            throw new HttpException(403, 'REGISTRATION_DISABLED', 'Public registration is disabled.');
        }

        $email = self::normalizeEmail($email);
        $errors = $this->validate($email, $password, $name);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($this->users->findByEmail($email) !== null) {
            throw new HttpException(409, 'EMAIL_TAKEN', 'An account with this email already exists.');
        }

        $id = $this->users->create($email, $this->hasher->hash($password), trim($name), 'user');
        $row = $this->users->findById($id);

        return self::publicUser($row ?? []);
    }

    /**
     * Verify credentials. Returns the public user or null; never reveals
     * whether the email exists.
     *
     * @return array<string, mixed>|null
     */
    public function attempt(string $email, string $password): ?array
    {
        $email = self::normalizeEmail($email);
        if ($email === '' || $password === '') {
            return null;
        }

        $user = $this->users->findByEmail($email);
        $hash = $user['password_hash'] ?? $this->hasher->dummyHash();
        $verified = $this->hasher->verify($password, (string) $hash);

        if ($user === null || !$verified || ($user['status'] ?? '') !== 'active') {
            return null;
        }

        if ($this->hasher->needsRehash((string) $hash)) {
            $this->users->updatePasswordHash((int) $user['id'], $this->hasher->hash($password));
        }
        $this->users->touchLogin((int) $user['id']);

        return self::publicUser($user);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function publicUser(array $row): array
    {
        return [
            'id'     => (int) ($row['id'] ?? 0),
            'email'  => (string) ($row['email'] ?? ''),
            'name'   => (string) ($row['name'] ?? ''),
            'role'   => (string) ($row['role'] ?? 'user'),
            'status' => (string) ($row['status'] ?? 'active'),
        ];
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** @return array<string, list<string>> */
    private function validate(string $email, string $password, string $name): array
    {
        $errors = [];

        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'][] = 'The email must be a valid address of at most 255 characters.';
        }
        if (strlen($password) < 12) {
            $errors['password'][] = 'The password must be at least 12 characters.';
        }
        if (strlen($password) > $this->hasher->maxLength()) {
            $errors['password'][] = 'The password is too long.';
        }
        if (trim($name) === '' || mb_strlen($name) > 120) {
            $errors['name'][] = 'The name must be between 1 and 120 characters.';
        }

        return $errors;
    }
}
