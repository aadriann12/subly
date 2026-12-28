<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\HealthProvider;

#[ApiResource(
    shortName: 'Health',
    operations: [
        new Get(
            uriTemplate: '/v1/health',
            uriVariables: [],
            openapi: new Operation(
                tags: ['Sistema'],
                summary: 'Comprobación pública de disponibilidad del servicio',
                security: [],
            ),
            provider: HealthProvider::class,
        ),
    ],
)]
final class HealthCheck
{
    public string $status = 'ok';
    public string $service = 'subly-backend';
    public string $stack = 'Symfony 7.4 + API Platform';
}
