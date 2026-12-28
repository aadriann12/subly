<?php

declare(strict_types=1);

namespace App\Infrastructure\ExchangeRate;

interface EcbRatesClientInterface
{
    public function fetchXml(bool $historical90Days): ?string;
}
