<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\PaymentMethodDeleteProcessor;
use App\State\Processor\PaymentMethodSaveProcessor;
use App\State\Provider\PaymentMethodCollectionProvider;
use App\State\Provider\PaymentMethodItemProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'PaymentMethod',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/payment-methods',
            openapi: new Operation(tags: ['Métodos de pago'], summary: 'Lista alias de métodos de pago (sin PAN ni CVV)'),
            provider: PaymentMethodCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/payment-methods',
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Métodos de pago'], summary: 'Crea un alias de método de pago'),
            processor: PaymentMethodSaveProcessor::class,
        ),
        new Put(
            uriTemplate: '/v1/payment-methods/{id}',
            read: false,
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Métodos de pago'], summary: 'Actualiza un alias de método de pago'),
            processor: PaymentMethodSaveProcessor::class,
        ),
        new Delete(
            uriTemplate: '/v1/payment-methods/{id}',
            openapi: new Operation(tags: ['Métodos de pago'], summary: 'Elimina un alias de método de pago'),
            provider: PaymentMethodItemProvider::class,
            processor: PaymentMethodDeleteProcessor::class,
        ),
    ],
)]
final class PaymentMethodResource
{
    #[ApiProperty(identifier: true)]
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $id = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 1, max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $name = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $type = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $bank = '';

    #[Assert\Regex(pattern: '/^(\d{4})?$/')]
    public string $last = '';

    #[Assert\Regex(pattern: '/^(?:[0-9]{4}-(?:0[1-9]|1[0-2]))?$/')]
    public string $expiry = '';

    #[Assert\Regex(pattern: '/^#[a-f0-9]{6}$/i')]
    public string $color = '#10b981';
}
