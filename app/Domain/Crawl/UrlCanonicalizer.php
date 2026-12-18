<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Deterministic URL canonicalization (blueprint 26.2).
 *
 * The canonical form is the deduplication key for the crawl frontier, the
 * visited set and persisted pages. Display URLs are stored separately.
 *
 * Rules: lowercase scheme/host, IDN to ASCII, drop default ports, strip
 * fragments, collapse slashes, resolve dot segments, normalize percent
 * encoding, remove index aliases, always strip the trailing slash except for
 * the root, strip tracking parameters, sort query keys and values.
 */
final class UrlCanonicalizer
{
    /** Removed query parameters (exact names, case-insensitive). */
    public const STRIPPED_PARAMS = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'gclid', 'fbclid', 'msclkid', 'yclid', 'mc_cid', 'mc_eid',
        '_ga', '_gl', 'session', 'sid', 'phpsessid', 'ref',
    ];

    public static function canonicalize(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $hash = strpos($url, '#');
        if ($hash !== false) {
            $url = substr($url, 0, $hash);
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            return $url;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return $url;
        }

        // parse_url may keep IPv6 brackets depending on the PHP build.
        $host = self::idnToAscii(strtolower(trim($parts['host'], '[]')));
        $hostForUrl = str_contains($host, ':') ? '[' . $host . ']' : $host;

        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        $path = $parts['path'] ?? '/';
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $path = self::removeDotSegments($path);
        $path = self::normalizePercentEncoding($path);
        $path = self::stripIndexAlias($path);

        if ($path === '') {
            $path = '/';
        } elseif ($path !== '/') {
            $path = rtrim($path, '/');
            if ($path === '') {
                $path = '/';
            }
        }

        $query = self::normalizeQuery($parts['query'] ?? '');

        return $scheme . '://' . $hostForUrl
            . ($port !== null ? ':' . $port : '')
            . $path
            . ($query !== '' ? '?' . $query : '');
    }

    /**
     * RFC 3986 section 5.2.4.
     */
    public static function removeDotSegments(string $path): string
    {
        $output = '';

        while ($path !== '') {
            if (str_starts_with($path, '../')) {
                $path = substr($path, 3);
            } elseif (str_starts_with($path, './')) {
                $path = substr($path, 2);
            } elseif (str_starts_with($path, '/./')) {
                $path = '/' . substr($path, 3);
            } elseif ($path === '/.') {
                $path = '/';
            } elseif (str_starts_with($path, '/../')) {
                $path = '/' . substr($path, 4);
                $output = self::dropLastSegment($output);
            } elseif ($path === '/..') {
                $path = '/';
                $output = self::dropLastSegment($output);
            } elseif ($path === '.' || $path === '..') {
                $path = '';
            } else {
                $next = strpos($path, '/', 1);
                if ($next === false) {
                    $output .= $path;
                    $path = '';
                } else {
                    $output .= substr($path, 0, $next);
                    $path = substr($path, $next);
                }
            }
        }

        return $output;
    }

    private static function dropLastSegment(string $output): string
    {
        $pos = strrpos($output, '/');

        return $pos === false ? '' : substr($output, 0, $pos);
    }

    private static function normalizePercentEncoding(string $path): string
    {
        $path = preg_replace_callback(
            '/%([0-9A-Fa-f]{2})/',
            static function (array $m): string {
                $char = chr((int) hexdec($m[1]));
                if (preg_match('/[A-Za-z0-9\-._~]/', $char) === 1) {
                    return $char;
                }

                return '%' . strtoupper($m[1]);
            },
            $path,
        ) ?? $path;

        $encoded = preg_replace_callback(
            '/[^A-Za-z0-9\-._~!$&\'()*+,;=:@%\/]+/u',
            static fn (array $m): string => rawurlencode($m[0]),
            $path,
        );

        return $encoded ?? $path;
    }

    private static function stripIndexAlias(string $path): string
    {
        $stripped = preg_replace('#/(index)\.(php|html?)/?$#i', '', $path) ?? $path;

        return $stripped === '' ? '/' : $stripped;
    }

    private static function normalizeQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        /** @var array<string, list<string>> $params */
        $params = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            $value = urldecode($value);

            if (in_array(strtolower($key), self::STRIPPED_PARAMS, true) || $value === '') {
                continue;
            }
            $params[$key][] = $value;
        }

        ksort($params);

        $pairs = [];
        foreach ($params as $key => $values) {
            sort($values);
            foreach ($values as $value) {
                $pairs[] = rawurlencode((string) $key) . '=' . rawurlencode($value);
            }
        }

        return implode('&', $pairs);
    }

    private static function idnToAscii(string $host): string
    {
        if (preg_match('/[^\x00-\x7F]/', $host) !== 1) {
            return $host;
        }
        if (!function_exists('idn_to_ascii')) {
            return $host;
        }

        $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return $ascii === false ? $host : strtolower($ascii);
    }
}
