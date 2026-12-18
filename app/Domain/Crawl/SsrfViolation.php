<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Raised when a URL targets a private, loopback, link-local or otherwise
 * forbidden address, or fails URL validation for outbound fetching.
 */
final class SsrfViolation extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $url)
    {
        parent::__construct("Blocked URL ({$reason}): {$url}");
    }
}
