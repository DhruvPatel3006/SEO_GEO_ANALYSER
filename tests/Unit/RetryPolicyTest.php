<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Crawl\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function testRetryableConditions(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);

        self::assertTrue($policy->shouldRetry(1, 429, null));
        self::assertTrue($policy->shouldRetry(1, 500, null));
        self::assertTrue($policy->shouldRetry(1, 503, null));
        self::assertTrue($policy->shouldRetry(1, 0, 'CONNECT_TIMEOUT'));
        self::assertTrue($policy->shouldRetry(1, 0, 'DNS_ERROR'));
    }

    public function testNonRetryableConditions(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);

        self::assertFalse($policy->shouldRetry(1, 404, null));
        self::assertFalse($policy->shouldRetry(1, 403, null));
        self::assertFalse($policy->shouldRetry(1, 0, 'TLS_ERROR'));
        self::assertFalse($policy->shouldRetry(3, 500, null), 'attempts exhausted');
    }

    public function testExponentialBackoffWithJitterBounds(): void
    {
        $policy = new RetryPolicy(baseDelayMs: 1000, maxDelayMs: 30000, jitterRatio: 0.25);

        for ($i = 0; $i < 20; $i++) {
            $first = $policy->delayMs(1);
            self::assertGreaterThanOrEqual(1000, $first);
            self::assertLessThanOrEqual(1250, $first);

            $second = $policy->delayMs(2);
            self::assertGreaterThanOrEqual(2000, $second);
            self::assertLessThanOrEqual(2500, $second);
        }
    }

    public function testRetryAfterAndCap(): void
    {
        $policy = new RetryPolicy(maxDelayMs: 30000);

        self::assertSame(5000, $policy->delayMs(1, 5));
        self::assertSame(30000, $policy->delayMs(1, 120));
    }
}
