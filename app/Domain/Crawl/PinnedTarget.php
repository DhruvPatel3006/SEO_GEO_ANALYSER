<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * A URL whose hostname has been validated and whose addresses are pinned for
 * the duration of the request (prevents DNS rebinding).
 */
final readonly class PinnedTarget
{
    /**
     * @param list<string> $ipv4
     * @param list<string> $ipv6
     */
    public function __construct(
        public string $url,
        public string $host,
        public int $port,
        public array $ipv4,
        public array $ipv6,
        public string $preference = 'ipv4_first',
    ) {
    }

    public function preferredAddress(): string
    {
        $ordered = $this->orderedAddresses();
        if ($ordered === []) {
            throw new \LogicException('No pinned address available.');
        }

        return $ordered[0];
    }

    /** @return list<string> */
    public function orderedAddresses(): array
    {
        return match ($this->preference) {
            'ipv6_first' => [...$this->ipv6, ...$this->ipv4],
            'system'     => [...$this->ipv4, ...$this->ipv6],
            default      => [...$this->ipv4, ...$this->ipv6],
        };
    }

    /**
     * curl resolve entry. IPv6 literals MUST be bracketed:
     *   example.com:443:203.0.113.10
     *   example.com:443:[2001:db8::10]
     */
    public function resolveEntry(): string
    {
        $address = $this->preferredAddress();
        $formatted = str_contains($address, ':') ? '[' . $address . ']' : $address;

        return $this->host . ':' . $this->port . ':' . $formatted;
    }
}
