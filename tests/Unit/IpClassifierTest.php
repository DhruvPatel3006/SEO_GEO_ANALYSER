<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\IpClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IpClassifierTest extends TestCase
{
    #[DataProvider('forbiddenAddresses')]
    public function testForbidden(string $ip): void
    {
        self::assertTrue(IpClassifier::isForbidden($ip), $ip . ' must be forbidden');
    }

    #[DataProvider('allowedAddresses')]
    public function testAllowed(string $ip): void
    {
        self::assertFalse(IpClassifier::isForbidden($ip), $ip . ' must be allowed');
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenAddresses(): iterable
    {
        yield 'loopback' => ['127.0.0.1'];
        yield 'private 10' => ['10.0.0.1'];
        yield 'private 172.16' => ['172.16.0.1'];
        yield 'private 172.31' => ['172.31.255.255'];
        yield 'private 192.168' => ['192.168.1.1'];
        yield 'metadata' => ['169.254.169.254'];
        yield 'zero' => ['0.0.0.0'];
        yield 'cgnat' => ['100.64.0.1'];
        yield 'multicast' => ['224.0.0.1'];
        yield 'broadcast' => ['255.255.255.255'];
        yield 'ipv6 loopback' => ['::1'];
        yield 'ipv6 unspecified' => ['::'];
        yield 'ipv6 link local' => ['fe80::1'];
        yield 'ipv6 unique local' => ['fc00::1'];
        yield 'ipv6 multicast' => ['ff02::1'];
        yield 'ipv6 documentation' => ['2001:db8::1'];
        yield 'mapped loopback' => ['::ffff:127.0.0.1'];
        yield 'mapped private' => ['::ffff:10.0.0.1'];
        yield 'nat64 loopback' => ['64:ff9b::7f00:1'];
        yield '6to4 private' => ['2002:7f00:1::1'];
        yield 'teredo' => ['2001:0:4136:e378:8000:63bf:3fff:fdd2'];
        yield 'zone id' => ['fe80::1%eth0'];
        yield 'garbage' => ['not-an-ip'];
    }

    /** @return iterable<string, array{string}> */
    public static function allowedAddresses(): iterable
    {
        yield 'public dns' => ['8.8.8.8'];
        yield 'public cloudflare' => ['1.1.1.1'];
        yield 'public example' => ['93.184.216.34'];
        yield 'just outside 172.16' => ['172.32.0.1'];
        yield 'just outside cgnat' => ['100.128.0.1'];
        yield 'public ipv6' => ['2606:4700:4700::1111'];
        yield 'mapped public' => ['::ffff:8.8.8.8'];
        yield 'nat64 public' => ['64:ff9b::808:808'];
    }
}
