<?php

declare(strict_types=1);

namespace OptimAI\Support;

/**
 * Thrown when environment configuration is missing or invalid.
 * Carries every validation error at once so startup fails with one message.
 */
final class ConfigException extends \RuntimeException
{
    /** @var list<string> */
    public readonly array $errors;

    /** @param list<string> $errors */
    public function __construct(array $errors)
    {
        $this->errors = $errors;
        parent::__construct("Invalid configuration:\n - " . implode("\n - ", $errors));
    }
}
