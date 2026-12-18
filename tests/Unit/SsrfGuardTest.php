<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\SsrfGuard;
use OptimAI\Domain\Crawl\SsrfViolation;
use PHPUnit\Framework\TestCase;

final class SsrfGuardTest extends TestCase
{
    /** @param list<string> $v4 @param list<string> $v6 */
    private function guard(array $v4, array $v6): SsrfGuard
    {
        return new SsrfGuard(static fn (string $host): array => [$v4, $v6]);
    }

    public function testPublicHostIsPinned(): void
    {
        $target = $this->guard(['93.184.216.34'], ['2606:2800:220:1:248:1893:25c8:1946'])
            ->validate('https://example.com/page');

        self::assertSame('93.184.216.34', $target->preferredAddress());
        self::assertSame('example.com:443:93.184.216.34', $target->resolveEntry());
    }

    public function testIpv6ResolveEntryIsBracketed(): void
    {
        $target = $this->guard([], ['2606:4700:4700::1111'])->validate('https://[2606:4700:4700::1111]/');

        self::assertSame('2606:4700:4700::1111', $target->preferredAddress());
        self::assertSame('2606:4700:4700::1111:443:[2606:4700:4700::1111]', $target->resolveEntry());
    }

    public function testPrivateDnsAnswerIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard(['127.0.0.1'], [])->validate('https://evil.example/');
    }

    public function testMixedPublicAndPrivateAnswersAreRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard(['93.184.216.34'], ['::1'])->validate('https://rebind.example/');
    }

    public function testNoDnsRecordsIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard([], [])->validate('https://nxdomain.example/');
    }

    public function testUserinfoIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard(['93.184.216.34'], [])->validate('https://user:pass@example.com/');
    }

    public function testNonStandardPortIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard(['93.184.216.34'], [])->validate('https://example.com:22/');
    }

    public function testNonHttpSchemeIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard(['93.184.216.34'], [])->validate('ftp://example.com/');
    }

    public function testPrivateIpLiteralIsRejected(): void
    {
        $this->expectException(SsrfViolation::class);
        $this->guard([], [])->validate('http://169.254.169.254/latest/meta-data/');
    }

    public function testPublicIpLiteralIsAccepted(): void
    {
        $target = $this->guard([], [])->validate('http://8.8.8.8/');

        self::assertSame('8.8.8.8', $target->preferredAddress());
    }
}
