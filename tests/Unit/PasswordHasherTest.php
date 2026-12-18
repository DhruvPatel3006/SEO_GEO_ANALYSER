<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Domain\Auth\PasswordHasher;
use PHPUnit\Framework\TestCase;

final class PasswordHasherTest extends TestCase
{
    public function testHashAndVerify(): void
    {
        $hasher = new PasswordHasher();
        $hash = $hasher->hash('correct-horse-battery');

        self::assertNotSame('correct-horse-battery', $hash);
        self::assertTrue($hasher->verify('correct-horse-battery', $hash));
        self::assertFalse($hasher->verify('wrong-password', $hash));
        self::assertFalse($hasher->needsRehash($hash));
    }

    public function testSaltsAreUnique(): void
    {
        $hasher = new PasswordHasher();

        self::assertNotSame($hasher->hash('same-password'), $hasher->hash('same-password'));
    }

    public function testDummyHashIsStableAndNeverVerifies(): void
    {
        $hasher = new PasswordHasher();

        self::assertSame($hasher->dummyHash(), $hasher->dummyHash());
        self::assertFalse($hasher->verify('anything', $hasher->dummyHash()));
    }
}
