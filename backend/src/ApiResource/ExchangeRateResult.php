<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\ExchangeRateProvider;

#[ApiResource(
    shortName: 'ExchangeRate',
    operations: [
        new Get(
            uriTemplate: '/v1/fx',
            uriVariables: [],
            openapi: new Operation(
                tags: ['Multimoneda'],
                summary: 'Tipos de cambio de referencia del BCE con caché local (?date=YYYY-MM-DD)',
            ),
            provider: ExchangeRateProvider::class,
        ),
    ],
)]
final class ExchangeRateResult
{
    public string $day = '';
    /** @var array<string, string> */
    public array $rates = ['EUR' => '1'];
}
