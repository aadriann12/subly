<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\NotificationClearProcessor;
use App\State\Provider\NotificationCollectionProvider;

#[ApiResource(
    shortName: 'Notification',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/notifications',
            openapi: new Operation(tags: ['Avisos'], summary: 'Lista avisos internos del usuario'),
            provider: NotificationCollectionProvider::class,
        ),
        new Delete(
            uriTemplate: '/v1/notifications',
            uriVariables: [],
            read: false,
            openapi: new Operation(tags: ['Avisos'], summary: 'Limpia el centro de avisos del usuario'),
            processor: NotificationClearProcessor::class,
        ),
    ],
)]
final class NotificationResource
{
    #[ApiProperty(identifier: true)]
    public string $id = '';
    /** @var array<string, mixed> */
    public array $data = [];
}
