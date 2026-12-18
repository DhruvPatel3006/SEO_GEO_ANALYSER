<?php

declare(strict_types=1);

namespace OptimAI\Worker;

/**
 * Thrown when a running job detected a cancellation request and its result
 * must be discarded.
 */
final class JobCancelledException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The job was cancelled.');
    }
}
