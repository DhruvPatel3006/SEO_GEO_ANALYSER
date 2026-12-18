<?php

declare(strict_types=1);

namespace OptimAI\Domain\Job;

/**
 * Raised when a deduplicated job is already queued or running.
 */
final class DuplicateJobException extends \RuntimeException
{
    public function __construct(public readonly string $dedupeKey)
    {
        parent::__construct("A job for '{$dedupeKey}' is already active.");
    }
}
