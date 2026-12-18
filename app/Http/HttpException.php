<?php

declare(strict_types=1);

namespace OptimAI\Http;

/**
 * An exception that maps to a specific HTTP response.
 * Anything thrown that is not an HttpException becomes a 500.
 */
class HttpException extends \RuntimeException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }
}
