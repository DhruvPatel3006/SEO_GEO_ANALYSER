<?php

declare(strict_types=1);

namespace OptimAI\Http;

/**
 * Security headers applied to every response of the application itself
 * (blueprint 11.7). The CSP differs between JSON APIs and HTML pages.
 */
final class SecurityHeaders
{
    public static function apply(bool $production): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: DENY');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        header('Cache-Control: no-store');

        if ($production) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
