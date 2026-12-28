<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\ExchangeRate\EcbXmlParser;
use PHPUnit\Framework\TestCase;

final class EcbXmlParserTest extends TestCase
{
    public function testParsesValidEcbXml(): void
    {
        $xml = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
          <Cube><Cube time="2024-02-01"><Cube currency="USD" rate="1.2300"/><Cube currency="GBP" rate="0.8500"/></Cube></Cube>
        </gesmes:Envelope>
        XML;
        $rows = EcbXmlParser::parse($xml);
        self::assertCount(1, $rows);
        self::assertSame('2024-02-01', $rows[0]['day']);
        self::assertSame('1.2300', $rows[0]['rates']['USD']);
        self::assertSame('0.8500', $rows[0]['rates']['GBP']);
    }

    public function testRejectsXxeEntityInjection(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><Cube/>';
        $this->expectException(DomainValidationException::class);
        EcbXmlParser::parse($xxe);
    }
}
