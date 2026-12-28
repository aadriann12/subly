<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\SubscriptionDeleteProcessor;
use App\State\Processor\SubscriptionSaveProcessor;
use App\State\Provider\SubscriptionCollectionProvider;
use App\State\Provider\SubscriptionItemProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Subscription',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/subscriptions',
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Lista las suscripciones del usuario'),
            provider: SubscriptionCollectionProvider::class,
        ),
        new Get(
            uriTemplate: '/v1/subscriptions/{id}',
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Obtiene una suscripción por UUID'),
            provider: SubscriptionItemProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/subscriptions',
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Crea o actualiza una suscripción (requiere X-Subly-Revision)'),
            processor: SubscriptionSaveProcessor::class,
        ),
        new Put(
            uriTemplate: '/v1/subscriptions/{id}',
            read: false,
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Actualiza una suscripción existente y registra eventos de cambio'),
            processor: SubscriptionSaveProcessor::class,
        ),
        new Delete(
            uriTemplate: '/v1/subscriptions/{id}',
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Elimina una suscripción (cascada en pagos/eventos y cola de adjuntos)'),
            provider: SubscriptionItemProvider::class,
            processor: SubscriptionDeleteProcessor::class,
        ),
    ],
)]
#[SublyAssert\ValidSubscription]
final class SubscriptionResource
{
    #[ApiProperty(identifier: true)]
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $id = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 1, max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $name = '';

    #[Assert\NotBlank]
    #[SublyAssert\MoneyString]
    public string $price = '0';

    #[Assert\Choice(choices: ['EUR', 'USD', 'GBP'])]
    public string $currency = 'EUR';

    #[Assert\Choice(choices: ['daily', 'weekly', 'fortnight', 'monthly', 'bimonthly', 'quarter', 'half', 'year', 'years', 'custom', 'once', 'prepaid'])]
    public string $period = 'monthly';

    #[Assert\Choice(choices: ['active', 'paused', 'cancelled', 'ending', 'trial', 'expired', 'pending'])]
    public string $state = 'active';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $start = '';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $next = '';

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $end = '';

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $deadline = '';

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $trial = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $category = 'Otros';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $provider = '';

    #[SublyAssert\MoneyString(maxValue: '100')]
    public string $tax = '0';

    #[SublyAssert\MoneyString]
    public string $discount = '0';

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $until = '';

    #[Assert\Range(min: 1, max: 3650)]
    public int $interval = 1;

    public bool $auto = true;

    public bool $archived = false;

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $method = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $account = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $plan = '';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $notes = '';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $description = '';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $tags = '';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $people = '';

    #[Assert\Choice(choices: ['unknown', 'low', 'medium', 'high'])]
    public string $usage = 'unknown';

    #[Assert\Range(min: 0, max: 5)]
    public int $rating = 0;

    #[Assert\Length(max: 500)]
    #[Assert\Regex(pattern: '/^(|https:\/\/.+)$/')]
    public string $url = '';

    #[SublyAssert\OffsetsList(allowEmpty: true)]
    public string $days = '';

    #[SublyAssert\MoneyString(allowEmpty: true)]
    public string $annual = '';

    public bool $shareable = false;

    #[SublyAssert\MoneyString(allowEmpty: true)]
    public string $individual = '';
}
