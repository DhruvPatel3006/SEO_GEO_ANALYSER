<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Stable frontier key: SHA-256 hex of the canonical URL.
 */
final class UrlKey
{
    public static function for(string $url): string
    {
        return hash('sha256', UrlCanonicalizer::canonicalize($url));
    }
}
