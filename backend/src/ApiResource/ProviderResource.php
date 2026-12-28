<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\ProviderCollectionProvider;

#[ApiResource(
    shortName: 'Provider',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/providers',
            openapi: new Operation(tags: ['Catálogo'], summary: 'Catálogo de proveedores y categorías (sin precios precargados)'),
            provider: ProviderCollectionProvider::class,
        ),
    ],
)]
final class ProviderResource
{
    #[ApiProperty(identifier: true)]
    public string $name = '';
    public string $domain = '';
    public string $category = '';
}
