<?php

declare(strict_types=1);

namespace OptimAI\Http;

/**
 * Per-session CSRF token: 32 random bytes, compared in constant time.
 * SameSite cookies are defense in depth, never a replacement.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function token(): string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    public function validate(?string $token): void
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || !is_string($token) || !hash_equals($expected, $token)) {
            throw new HttpException(419, 'CSRF_INVALID', 'Invalid or missing CSRF token.');
        }
    }

    public function rotate(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }
}
