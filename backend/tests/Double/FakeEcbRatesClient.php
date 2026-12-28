<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\ExchangeRate\EcbRatesClientInterface;

final class FakeEcbRatesClient implements EcbRatesClientInterface
{
    public ?string $xml = null;

    public function fetchXml(bool $historical90Days): ?string
    {
        return $this->xml;
    }
}
