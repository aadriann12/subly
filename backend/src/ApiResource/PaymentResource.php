<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\PaymentCreateProcessor;
use App\State\Provider\PaymentCollectionProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Payment',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/payments',
            openapi: new Operation(tags: ['Pagos'], summary: 'Lista movimientos de caja (cobros, reembolsos, fallos y descuentos)'),
            provider: PaymentCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/payments',
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Pagos'], summary: 'Registra un cobro confirmado, reembolso conciliado, fallo o descuento'),
            processor: PaymentCreateProcessor::class,
        ),
    ],
)]
final class PaymentResource
{
    #[ApiProperty(identifier: true)]
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $id = '';

    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $sub = '';

    #[Assert\Choice(choices: ['paid', 'refund', 'failed', 'discount'])]
    public string $kind = 'paid';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $due = '';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $date = '';

    #[Assert\NotBlank]
    #[SublyAssert\MoneyString]
    public string $amount = '0';

    #[Assert\Choice(choices: ['EUR', 'USD', 'GBP'])]
    public string $currency = 'EUR';

    /** @var array<string, string> */
    public array $rates = ['EUR' => '1'];

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $rateDate = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $method = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $provider = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $category = '';
}
