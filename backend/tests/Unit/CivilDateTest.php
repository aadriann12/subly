<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainValidationException;
use App\Domain\Finance\CivilDate;
use PHPUnit\Framework\TestCase;

final class CivilDateTest extends TestCase
{
    public function testAnchorPreservationAcrossLeapAndShortMonths(): void
    {
        self::assertSame('2024-02-29', CivilDate::addMonths('2024-01-31', 1));
        self::assertSame('2024-03-31', CivilDate::addMonths('2024-01-31', 2));
        self::assertSame('2024-04-30', CivilDate::addMonths('2024-01-31', 3));
        self::assertSame('2025-02-28', CivilDate::addMonths('2025-01-31', 1));
        self::assertSame('2028-02-29', CivilDate::addMonths('2024-02-29', 48));
    }

    public function testDstSafeDayAddition(): void
    {
        self::assertSame('2024-04-01', CivilDate::plusDays('2024-03-31', 1));
        self::assertSame('2024-10-28', CivilDate::plusDays('2024-10-27', 1));
        self::assertSame(1, CivilDate::daysBetween('2024-03-31', '2024-04-01'));
    }

    public function testTimeZoneValidationAndToday(): void
    {
        self::assertTrue(CivilDate::isValidTimeZone('Europe/Madrid'));
        self::assertFalse(CivilDate::isValidTimeZone('Mars/Olympus'));
        $instant = new \DateTimeImmutable('2026-01-01T00:30:00Z');
        self::assertSame('2026-01-01', CivilDate::today('Europe/Madrid', $instant));
        self::assertSame('2025-12-31', CivilDate::today('Pacific/Pago_Pago', $instant));
    }

    public function testRejectsInvalidDates(): void
    {
        $this->expectException(DomainValidationException::class);
        CivilDate::assertValid('2025-02-29');
    }
}
