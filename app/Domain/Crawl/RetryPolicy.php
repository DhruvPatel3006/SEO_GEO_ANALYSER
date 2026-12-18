<?php

declare(strict_types=1);

namespace OptimAI\Domain\Crawl;

/**
 * Retry decisions and delays for idempotent crawl requests (blueprint 6.4).
 */
final readonly class RetryPolicy
{
    public function __construct(
        public int $maxAttempts = 3,
        public int $baseDelayMs = 1000,
        public int $maxDelayMs = 30000,
        public float $jitterRatio = 0.25,
        public int $retryBudgetPercent = 10,
    ) {
    }

    public function shouldRetry(int $attempt, int $statusCode, ?string $errorCode, ?int $retryAfterSeconds = null): bool
    {
        if ($attempt >= $this->maxAttempts) {
            return false;
        }
        if ($statusCode === 429 || $statusCode >= 500) {
            return true;
        }
        if ($statusCode === 0 && in_array($errorCode, ['CONNECT_TIMEOUT', 'DNS_ERROR'], true)) {
            return true;
        }

        return false;
    }

    public function delayMs(int $attempt, ?int $retryAfterSeconds = null): int
    {
        if ($retryAfterSeconds !== null) {
            return min($retryAfterSeconds * 1000, $this->maxDelayMs);
        }

        $base = min($this->baseDelayMs * (2 ** max(0, $attempt - 1)), $this->maxDelayMs);
        $jitter = (int) round($base * $this->jitterRatio);

        return $base + ($jitter > 0 ? random_int(0, $jitter) : 0);
    }
}
