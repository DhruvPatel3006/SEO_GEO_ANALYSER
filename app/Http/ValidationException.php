<?php

declare(strict_types=1);

namespace OptimAI\Http;

/**
 * 422 error carrying per-field messages for the API envelope.
 */
final class ValidationException extends HttpException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(array $fields)
    {
        parent::__construct(422, 'VALIDATION_FAILED', 'The given data was invalid.', $fields);
    }
}
