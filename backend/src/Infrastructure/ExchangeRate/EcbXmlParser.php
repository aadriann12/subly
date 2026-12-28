<?php

declare(strict_types=1);

namespace App\Infrastructure\ExchangeRate;

use App\Domain\Exception\DomainValidationException;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\MoneyMath;

final class EcbXmlParser
{
    /**
     * Parsea XML de referencia del Banco Central Europeo de forma segura (sin XXE ni red).
     *
     * @return list<array{day: string, rates: array{EUR: string, USD: string, GBP: string}}>
     */
    public static function parse(string $xml): array
    {
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new DomainValidationException('XML de tasas de cambio rechazado por seguridad.');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument();
            $loaded = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOBLANKS);
            if (!$loaded) {
                throw new DomainValidationException('XML de tasas de cambio malformado.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $rows = [];
        $cubes = $doc->getElementsByTagName('Cube');
        foreach ($cubes as $cube) {
            if (!$cube->hasAttribute('time')) {
                continue;
            }
            $day = $cube->getAttribute('time');
            if (!CivilDate::isValid($day)) {
                continue;
            }
            $usd = null;
            $gbp = null;
            foreach ($cube->childNodes as $child) {
                if (!$child instanceof \DOMElement || $child->localName !== 'Cube') {
                    continue;
                }
                $currency = $child->getAttribute('currency');
                $rate = $child->getAttribute('rate');
                if ($currency === 'USD' && MoneyMath::isValidRate($rate)) {
                    $usd = $rate;
                } elseif ($currency === 'GBP' && MoneyMath::isValidRate($rate)) {
                    $gbp = $rate;
                }
            }
            if ($usd !== null && $gbp !== null) {
                $rows[] = [
                    'day' => $day,
                    'rates' => ['EUR' => '1', 'USD' => $usd, 'GBP' => $gbp],
                ];
            }
        }

        return $rows;
    }
}
