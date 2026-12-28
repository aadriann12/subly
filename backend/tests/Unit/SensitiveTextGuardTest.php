<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Validation\SensitiveTextGuard;
use PHPUnit\Framework\TestCase;

final class SensitiveTextGuardTest extends TestCase
{
    public function testDetectsPanAndNullBytes(): void
    {
        self::assertTrue(SensitiveTextGuard::containsCardLikeSequence('4111 2222 3333 4444'));
        self::assertTrue(SensitiveTextGuard::containsCombinedMethodDigits('Visa 4111', '2222 3333', '4444', ''));
        self::assertTrue(SensitiveTextGuard::containsNullByte("a\0b"));
        self::assertFalse(SensitiveTextGuard::containsCardLikeSequence('Terminada en 4242'));
    }
}
