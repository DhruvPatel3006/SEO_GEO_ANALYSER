<?php

declare(strict_types=1);

namespace OptimAI\Domain\Auth;

/**
 * Password hashing policy. Argon2id when the PHP build supports it,
 * bcrypt cost 12 otherwise (both are one-way adaptive hashes).
 */
final class PasswordHasher
{
    private readonly string $algorithm;

    /** @var array<string, int> */
    private readonly array $options;

    public function __construct()
    {
        if (defined('PASSWORD_ARGON2ID')) {
            $this->algorithm = PASSWORD_ARGON2ID;
            $this->options = ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 4];
        } else {
            $this->algorithm = PASSWORD_BCRYPT;
            $this->options = ['cost' => 12];
        }
    }

    public function maxLength(): int
    {
        return $this->algorithm === PASSWORD_BCRYPT ? 72 : 1024;
    }

    public function hash(string $password): string
    {
        return password_hash($password, $this->algorithm, $this->options);
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }

    /**
     * A valid hash verified against when the account does not exist, so
     * response timing does not reveal which emails are registered.
     */
    public function dummyHash(): string
    {
        static $dummy = null;

        return $dummy ??= $this->hash('dummy-password-never-matches');
    }
}
