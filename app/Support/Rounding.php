<?php

declare(strict_types=1);

namespace OptimAI\Support;

/**
 * Deterministic rounding used by every score, ratio and cost.
 * Blueprint 22.4: one rounding helper only, half-up, never banker's rounding.
 */
final class Rounding
{
    public const VERSION = 'half-up-1';

    public static function ratio(int $affected, int $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round($affected / $total, 4, PHP_ROUND_HALF_UP);
    }

    public static function decimal(float $value, int $precision): float
    {
        return round($value, $precision, PHP_ROUND_HALF_UP);
    }

    public static function toInt(float $value): int
    {
        return (int) round($value, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Category score: 100 * (1 - raw / max), clamped to [0, 100], 2 decimals.
     */
    public static function categoryScore(float $rawDeduction, float $maxDeduction): float
    {
        if ($maxDeduction <= 0.0) {
            return 100.0;
        }

        $score = 100.0 * (1.0 - $rawDeduction / $maxDeduction);

        return self::decimal(max(0.0, min(100.0, $score)), 2);
    }
}
