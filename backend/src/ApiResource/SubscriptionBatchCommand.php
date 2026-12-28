<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\SubscriptionBatchProcessor;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'SubscriptionBatch',
    operations: [
        new Post(
            uriTemplate: '/v1/subscriptions/batch',
            uriVariables: [],
            openapi: new Operation(tags: ['Suscripciones'], summary: 'Guarda o importa hasta 500 suscripciones de forma atómica'),
            processor: SubscriptionBatchProcessor::class,
        ),
    ],
)]
final class SubscriptionBatchCommand
{
    /** @var list<array<string, mixed>> */
    #[Assert\Count(min: 1, max: 500)]
    public array $items = [];

    public bool $imported = false;

    public ?int $revision = null;
}
