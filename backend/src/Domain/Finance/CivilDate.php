<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Exception\DomainValidationException;

final class CivilDate
{
    public const MIN_DATE = '1900-01-01';
    public const MAX_DATE = '9999-12-31';

    public static function isValid(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if (!checkdate($month, $day, $year)) {
            return false;
        }

        return $date >= self::MIN_DATE && $date <= self::MAX_DATE;
    }

    public static function assertValid(string $date): string
    {
        if (!self::isValid($date)) {
            throw new DomainValidationException(sprintf('Fecha civil inválida: %s', $date));
        }

        return $date;
    }

    public static function isValidTimeZone(string $timeZone): bool
    {
        if ($timeZone === '') {
            return false;
        }
        try {
            new \DateTimeZone($timeZone);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function today(string $timeZone, ?\DateTimeImmutable $now = null): string
    {
        if (!self::isValidTimeZone($timeZone)) {
            throw new DomainValidationException(sprintf('Zona horaria inválida: %s', $timeZone));
        }
        $instant = $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $instant->setTimezone(new \DateTimeZone($timeZone))->format('Y-m-d');
    }

    /**
     * Suma días civiles en UTC para evitar saltos por horario de verano (DST).
     */
    public static function plusDays(string $date, int $days): string
    {
        self::assertValid($date);
        $utc = new \DateTimeZone('UTC');
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $utc);
        if ($dt === false) {
            throw new DomainValidationException(sprintf('Fecha civil inválida: %s', $date));
        }
        if ($days === 0) {
            return $date;
        }
        $sign = $days > 0 ? '+' : '-';
        $abs = abs($days);
        $shifted = $dt->modify(sprintf('%s%d days', $sign, $abs));

        return $shifted->format('Y-m-d');
    }

    /**
     * Suma meses conservando el día ancla original (p. ej. 31 ene -> 28/29 feb -> 31 mar).
     */
    public static function addMonths(string $date, int $months): string
    {
        self::assertValid($date);
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);
        $anchorDay = (int) substr($date, 8, 2);

        $totalMonths = ($year * 12) + ($month - 1) + $months;
        $targetYear = intdiv($totalMonths, 12);
        $targetMonthIndex = $totalMonths % 12;
        if ($targetMonthIndex < 0) {
            $targetMonthIndex += 12;
            --$targetYear;
        }
        $targetMonth = $targetMonthIndex + 1;
        $daysInTargetMonth = self::daysInMonth($targetYear, $targetMonth);
        $targetDay = min($anchorDay, $daysInTargetMonth);

        return sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay);
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return match ($month) {
            1, 3, 5, 7, 8, 10, 12 => 31,
            4, 6, 9, 11 => 30,
            2 => self::isLeapYear($year) ? 29 : 28,
            default => throw new DomainValidationException(sprintf('Mes inválido: %d', $month)),
        };
    }

    public static function isLeapYear(int $year): bool
    {
        return ($year % 4 === 0 && $year % 100 !== 0) || ($year % 400 === 0);
    }

    public static function daysBetween(string $from, string $to): int
    {
        self::assertValid($from);
        self::assertValid($to);
        $utc = new \DateTimeZone('UTC');
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $from, $utc);
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $to, $utc);
        if ($a === false || $b === false) {
            throw new DomainValidationException('Fechas civiles inválidas.');
        }

        return (int) $a->diff($b)->format('%r%a');
    }

    public static function dayOfWeekUtc(string $date): int
    {
        self::assertValid($date);
        $utc = new \DateTimeZone('UTC');
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $utc);
        if ($dt === false) {
            throw new DomainValidationException(sprintf('Fecha civil inválida: %s', $date));
        }

        return (int) $dt->format('w'); // 0=Sunday .. 6=Saturday
    }
}
