<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Validates an outbound URL and pins the resolved addresses for the request.
 *
 * The resolver is injectable so the security tests can simulate hostile DNS
 * (private answers, mixed public/private answers, rebinding) without network.
 */
final class SsrfGuard
{
    /** @var callable(string): array{0: list<string>, 1: list<string>}|null */
    private $resolver;

    /** @var list<int> */
    private array $allowedPorts;

    /**
     * @param (callable(string): array{0: list<string>, 1: list<string>})|null $resolver
     * @param list<int> $allowedPorts
     */
    public function __construct(?callable $resolver = null, array $allowedPorts = [80, 443], private readonly string $preference = 'ipv4_first')
    {
        $this->resolver = $resolver;
        $this->allowedPorts = $allowedPorts;
    }

    /** @throws SsrfViolation */
    public function validate(string $url): PinnedTarget
    {
        $parts = parse_url(trim($url));
        if ($parts === false || !isset($parts['host'])) {
            throw new SsrfViolation('invalid_url', $url);
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new SsrfViolation('scheme_not_allowed', $url);
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new SsrfViolation('userinfo_not_allowed', $url);
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, $this->allowedPorts, true)) {
            throw new SsrfViolation('port_not_allowed', $url);
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '') {
            throw new SsrfViolation('empty_host', $url);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (IpClassifier::isForbidden($host)) {
                throw new SsrfViolation('forbidden_ip', $url);
            }
            $isV6 = str_contains($host, ':');

            return new PinnedTarget($url, $host, $port, $isV6 ? [] : [$host], $isV6 ? [$host] : [], $this->preference);
        }

        [$ipv4, $ipv6] = $this->resolve($host);
        if ($ipv4 === [] && $ipv6 === []) {
            throw new SsrfViolation('dns_no_records', $url);
        }
        // If ANY record is forbidden, reject the whole host (mixed answers are
        // a classic rebinding bypass).
        foreach ([...$ipv4, ...$ipv6] as $ip) {
            if (IpClassifier::isForbidden($ip)) {
                throw new SsrfViolation('resolves_to_forbidden_ip', $url);
            }
        }

        return new PinnedTarget($url, $host, $port, $ipv4, $ipv6, $this->preference);
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function resolve(string $host): array
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($host);
        }

        $ipv4 = [];
        $ipv6 = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        foreach (is_array($records) ? $records : [] as $record) {
            if (isset($record['ip'], $record['type']) && $record['type'] === 'A') {
                $ipv4[] = (string) $record['ip'];
            } elseif (isset($record['ipv6']) && ($record['type'] ?? '') === 'AAAA') {
                $ipv6[] = (string) $record['ipv6'];
            }
        }
        if ($ipv4 === [] && $ipv6 === []) {
            $legacy = gethostbynamel($host);
            $ipv4 = is_array($legacy) ? $legacy : [];
        }

        return [array_values(array_unique($ipv4)), array_values(array_unique($ipv6))];
    }
}
