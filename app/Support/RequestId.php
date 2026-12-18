<?php

declare(strict_types=1);

namespace OptimAI\Support;

/**
 * Per-process request identifier used to correlate logs and error responses.
 */
final class RequestId
{
    private static ?string $id = null;

    public static function get(): string
    {
        return self::$id ??= bin2hex(random_bytes(12));
    }

    /**
     * Adopt an inbound id only when it is well formed, otherwise keep a fresh one.
     */
    public static function adopt(?string $candidate): void
    {
        if (is_string($candidate) && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $candidate) === 1) {
            self::$id = $candidate;
        }
    }

    public static function reset(): void
    {
        self::$id = null;
    }
}
