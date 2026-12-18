<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Classifies IP addresses as public or forbidden for outbound requests
 * (blueprint 26.1). Uses binary prefix comparison, never string matching.
 */
final class IpClassifier
{
    /** @var list<string> */
    private const FORBIDDEN_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4',
        '240.0.0.0/4', '255.255.255.255/32',
    ];

    /** @var list<string> */
    private const FORBIDDEN_V6 = [
        '::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
        // Teredo and 6to4 embed an IPv4 address in a way that bypasses naive checks.
        '2001::/32', '2002::/16',
    ];

    public static function isForbidden(string $ip): bool
    {
        if (str_contains($ip, '%')) {
            return true; // zone identifier
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true; // unparseable is never allowed
        }

        if (strlen($packed) === 4) {
            return self::inAny($ip, self::FORBIDDEN_V4);
        }

        $embedded = self::embeddedIpv4($packed);
        if ($embedded !== null && self::inAny($embedded, self::FORBIDDEN_V4)) {
            return true;
        }

        return self::inAny($ip, self::FORBIDDEN_V6);
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr, 2) + [1 => '128'];
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($network);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }

    /**
     * Extract an IPv4 address embedded in an IPv6 form (mapped, NAT64 or
     * IPv4-compatible), or null when the address is plain IPv6.
     */
    private static function embeddedIpv4(string $packed): ?string
    {
        $prefixes = ['::ffff:0:0/96', '64:ff9b::/96', '::/96'];
        $ip = inet_ntop($packed);
        if ($ip === false) {
            return null;
        }
        foreach ($prefixes as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return inet_ntop(substr($packed, 12, 4)) ?: null;
            }
        }

        return null;
    }

    /** @param list<string> $cidrs */
    private static function inAny(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }
}
