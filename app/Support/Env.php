<?php

declare(strict_types=1);

namespace OptimAI\Support;

use Dotenv\Dotenv;

/**
 * Environment variable access with typed casting helpers.
 *
 * Values are read from $_ENV, then $_SERVER, then getenv(), so the class works
 * with phpdotenv, php-fpm (clear_env=no), Apache SetEnv and CLI exports alike.
 */
final class Env
{
    private static bool $loaded = false;

    public static function load(string $root): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        if (!is_file($root . '/.env')) {
            return;
        }

        Dotenv::createImmutable($root)->safeLoad();
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if (!is_string($value)) {
            return $default;
        }

        return $value;
    }

    public static function string(string $key, string $default = ''): string
    {
        return self::get($key, $default) ?? $default;
    }

    public static function int(string $key, ?int $default = null): ?int
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        if (!preg_match('/^-?\d+$/', $value)) {
            throw new \InvalidArgumentException("Environment variable {$key} must be an integer, got '{$value}'.");
        }

        return (int) $value;
    }

    public static function bool(string $key, ?bool $default = null): ?bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($parsed === null) {
            throw new \InvalidArgumentException("Environment variable {$key} must be a boolean, got '{$value}'.");
        }

        return $parsed;
    }

    public static function float(string $key, ?float $default = null): ?float
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException("Environment variable {$key} must be numeric, got '{$value}'.");
        }

        return (float) $value;
    }
}
