<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\PushDeviceRegisterProcessor;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'PushDevice',
    operations: [
        new Post(
            uriTemplate: '/v1/push-devices',
            uriVariables: [],
            openapi: new Operation(tags: ['Avisos'], summary: 'Registra un endpoint Web Push de proveedor permitido'),
            processor: PushDeviceRegisterProcessor::class,
        ),
    ],
)]
final class PushDeviceCommand
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 1000)]
    #[Assert\Regex(pattern: '#^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com)/[\w:/=-]+$#')]
    public string $endpoint = '';

    /** @var array<string, string> */
    #[Assert\NotBlank]
    public array $keys = [];
}
