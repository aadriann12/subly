<?php

declare(strict_types=1);

namespace App\Domain\Export;

use App\Domain\Finance\CivilDate;

final class IcsCalendarExporter
{
    /**
     * Exporta eventos en formato iCalendar RFC 5545 con CRLF y UID estable.
     * Conserva el dominio @subcontrol en UID para mantener compatibilidad con exportaciones previas.
     *
     * @param list<array{id: string, name: string, date: string}> $items
     */
    public static function export(array $items): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Subly//Calendar//ES',
        ];

        foreach ($items as $item) {
            $compact = str_replace('-', '', $item['date']);
            $nextCompact = str_replace('-', '', CivilDate::plusDays($item['date'], 1));
            $safeId = self::escapeUid($item['id']);
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = sprintf('UID:%s-%s@subcontrol', $safeId, $compact);
            $lines[] = sprintf('DTSTART;VALUE=DATE:%s', $compact);
            $lines[] = sprintf('DTEND;VALUE=DATE:%s', $nextCompact);
            $lines[] = 'SUMMARY:'.self::escapeText($item['name']);
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    private static function escapeText(string $value): string
    {
        $escaped = str_replace(['\\', ';', ','], ['\\\\', '\\;', '\\,'], $value);

        return str_replace(["\r\n", "\r", "\n"], ' ', $escaped);
    }

    private static function escapeUid(string $value): string
    {
        return (string) preg_replace('/[^a-zA-Z0-9._-]/', '', $value);
    }
}
