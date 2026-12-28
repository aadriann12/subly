<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\AttachmentCollectionProvider;

#[ApiResource(
    shortName: 'Attachment',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/attachments',
            openapi: new Operation(tags: ['Archivos'], summary: 'Lista metadatos de adjuntos del usuario'),
            provider: AttachmentCollectionProvider::class,
        ),
    ],
)]
final class AttachmentResource
{
    #[ApiProperty(identifier: true)]
    public string $id = '';
    public string $sub = '';
    /** @var array<string, mixed> */
    public array $data = [];
}
