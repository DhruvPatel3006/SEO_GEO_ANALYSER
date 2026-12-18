<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Support\Rounding;
use PHPUnit\Framework\TestCase;

final class RoundingTest extends TestCase
{
    public function testRatioRoundsHalfUpToFourDecimals(): void
    {
        self::assertSame(0.3333, Rounding::ratio(1, 3));
        self::assertSame(0.6667, Rounding::ratio(2, 3));
        self::assertSame(0.25, Rounding::ratio(30, 120));
    }

    public function testRatioWithZeroTotalIsZero(): void
    {
        self::assertSame(0.0, Rounding::ratio(0, 0));
    }

    public function testDecimalRoundsHalfUp(): void
    {
        self::assertSame(1.13, Rounding::decimal(1.125, 2));
    }

    public function testToIntRoundsHalfUp(): void
    {
        self::assertSame(83, Rounding::toInt(82.5));
        self::assertSame(82, Rounding::toInt(82.4));
    }

    public function testCategoryScore(): void
    {
        self::assertSame(80.0, Rounding::categoryScore(20.0, 100.0));
        self::assertSame(0.0, Rounding::categoryScore(150.0, 100.0));
        self::assertSame(100.0, Rounding::categoryScore(0.0, 0.0));
    }
}
