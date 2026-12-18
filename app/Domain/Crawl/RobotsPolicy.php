<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * robots.txt policy per RFC 9309.
 *
 * - Groups are selected by the most specific matching user-agent token
 *   (case-insensitive); the "*" group is used only when nothing specific matches.
 * - Paths are matched case-sensitively, longest match wins, Allow wins ties.
 * - "*" wildcards and a trailing "$" anchor are supported.
 * - Percent-encoded unreserved characters are decoded before comparison.
 */
final class RobotsPolicy
{
    /**
     * @param list<array{agents: list<string>, rules: list<array{type: string, path: string}>, crawl_delay: float|null}> $groups
     * @param list<string> $sitemaps
     */
    private function __construct(
        private readonly array $groups,
        private readonly array $sitemaps,
        private readonly ?bool $forced,
    ) {
    }

    public static function parse(string $content): self
    {
        $groups = [];
        $sitemaps = [];
        $current = null;
        $seenRule = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));
            if ($line === '') {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $field = strtolower(trim(substr($line, 0, $pos)));
            $value = trim(substr($line, $pos + 1));

            switch ($field) {
                case 'user-agent':
                    if ($current === null || $seenRule) {
                        $groups[] = ['agents' => [], 'rules' => [], 'crawl_delay' => null];
                        $current = count($groups) - 1;
                        $seenRule = false;
                    }
                    $groups[$current]['agents'][] = strtolower($value);
                    break;

                case 'allow':
                case 'disallow':
                    if ($current === null) {
                        break;
                    }
                    $seenRule = true;
                    if ($value !== '') {
                        $groups[$current]['rules'][] = ['type' => $field, 'path' => $value];
                    }
                    break;

                case 'crawl-delay':
                    if ($current !== null && is_numeric($value)) {
                        $groups[$current]['crawl_delay'] = (float) $value;
                        // Non-standard directive: it still terminates the
                        // agent block, so a following User-agent starts a group.
                        $seenRule = true;
                    }
                    break;

                case 'sitemap':
                    if ($value !== '') {
                        $sitemaps[] = $value;
                    }
                    break;
            }
        }

        return new self($groups, array_values(array_unique($sitemaps)), null);
    }

    public static function allowAll(): self
    {
        return new self([], [], true);
    }

    public static function disallowAll(): self
    {
        return new self([], [], false);
    }

    public function isAllowed(string $path, string $userAgent): bool
    {
        if ($this->forced !== null) {
            return $this->forced;
        }

        $groups = $this->matchingGroups($userAgent);
        if ($groups === []) {
            return true;
        }

        $path = self::normalize($path === '' ? '/' : $path);
        $bestLength = -1;
        $allowed = true;

        foreach ($groups as $group) {
            foreach ($group['rules'] as $rule) {
                $rulePath = self::normalize($rule['path']);
                if (!self::matches($rulePath, $path)) {
                    continue;
                }
                $length = strlen($rulePath);
                if ($length > $bestLength || ($length === $bestLength && $rule['type'] === 'allow')) {
                    $bestLength = $length;
                    $allowed = $rule['type'] === 'allow';
                }
            }
        }

        return $allowed;
    }

    public function crawlDelay(string $userAgent): ?float
    {
        $delays = [];
        foreach ($this->matchingGroups($userAgent) as $group) {
            if ($group['crawl_delay'] !== null) {
                $delays[] = $group['crawl_delay'];
            }
        }

        return $delays === [] ? null : max($delays);
    }

    /** @return list<string> */
    public function sitemaps(): array
    {
        return $this->sitemaps;
    }

    /** @return list<array{agents: list<string>, rules: list<array{type: string, path: string}>, crawl_delay: float|null}> */
    private function matchingGroups(string $userAgent): array
    {
        $product = strtolower(trim(explode('/', $userAgent, 2)[0]));
        $specific = [];
        $wildcard = [];
        $best = -1;

        foreach ($this->groups as $group) {
            foreach ($group['agents'] as $agent) {
                if ($agent === '*') {
                    $wildcard[] = $group;
                    continue;
                }
                if ($agent !== '' && str_starts_with($product, $agent)) {
                    $length = strlen($agent);
                    if ($length > $best) {
                        $best = $length;
                        $specific = [$group];
                    } elseif ($length === $best) {
                        $specific[] = $group;
                    }
                }
            }
        }

        return $best >= 0 ? $specific : $wildcard;
    }

    private static function matches(string $rule, string $path): bool
    {
        if ($rule === '') {
            return false;
        }

        $anchored = str_ends_with($rule, '$');
        if ($anchored) {
            $rule = substr($rule, 0, -1);
        }

        $pattern = str_replace('\*', '.*', preg_quote($rule, '#'));

        return (bool) preg_match('#^' . $pattern . ($anchored ? '$' : '') . '#', $path);
    }

    private static function normalize(string $value): string
    {
        return (string) preg_replace_callback(
            '/%([0-9A-Fa-f]{2})/',
            static function (array $m): string {
                $char = chr((int) hexdec($m[1]));

                return preg_match('/[A-Za-z0-9\-._~]/', $char) === 1 ? $char : '%' . strtoupper($m[1]);
            },
            $value,
        );
    }
}
