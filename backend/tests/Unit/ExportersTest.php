<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Export\IcsCalendarExporter;
use App\Domain\Export\SafeCsvExporter;
use PHPUnit\Framework\TestCase;

final class ExportersTest extends TestCase
{
    public function testCsvNeutralizesFormulas(): void
    {
        $csv = SafeCsvExporter::export([['name' => '=SUM(A1:A2)', 'notes' => '+cmd']]);
        self::assertStringContainsString("'=SUM(A1:A2)", $csv);
        self::assertStringContainsString("'+cmd", $csv);
    }

    public function testIcsPreservesStableUidAndPreventsInjection(): void
    {
        $ics = IcsCalendarExporter::export([
            ['id' => 'a', 'name' => "Hosting\nEND:VEVENT", 'date' => '2024-01-31'],
        ]);
        self::assertStringContainsString("PRODID:-//Subly//Calendar//ES\r\n", $ics);
        self::assertStringContainsString("UID:a-20240131@subcontrol\r\n", $ics);
        self::assertSame(1, substr_count($ics, "\r\nEND:VEVENT"));
    }
}
