<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\ReportCreateProcessor;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Report',
    operations: [
        new Post(
            uriTemplate: '/v1/reports',
            uriVariables: [],
            openapi: new Operation(tags: ['Soporte'], summary: 'Envía una incidencia o sugerencia'),
            processor: ReportCreateProcessor::class,
        ),
    ],
)]
final class ReportCommand
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 1, max: 1500)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $body = '';
}
