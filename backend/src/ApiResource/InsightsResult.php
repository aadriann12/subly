<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\InsightsProvider;

#[ApiResource(
    shortName: 'Insights',
    operations: [
        new Get(
            uriTemplate: '/v1/insights',
            uriVariables: [],
            openapi: new Operation(
                tags: ['Ahorro'],
                summary: 'Recomendaciones explicables y ahorro potencial sin sumar alternativas incompatibles',
            ),
            provider: InsightsProvider::class,
        ),
    ],
)]
final class InsightsResult
{
    public string $date = '';
    public string $currency = 'EUR';
    public bool $missingRates = false;
    public string $potentialMonthly = '0.00';
    public string $potentialAnnual = '0.00';
    /** @var list<array<string, mixed>> */
    public array $tips = [];
}
