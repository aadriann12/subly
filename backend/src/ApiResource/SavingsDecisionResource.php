<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\SavingsDecisionProcessor;
use App\State\Provider\SavingsDecisionCollectionProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'SavingsDecision',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/savings-decisions',
            openapi: new Operation(tags: ['Ahorro'], summary: 'Lista decisiones de ahorro (accept, dismiss, later)'),
            provider: SavingsDecisionCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/savings-decisions',
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Ahorro'], summary: 'Registra una decisión sobre una recomendación (no cancela el contrato)'),
            processor: SavingsDecisionProcessor::class,
        ),
    ],
)]
final class SavingsDecisionResource
{
    #[ApiProperty(identifier: true)]
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $id = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $key = '';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $until = '';

    #[Assert\Choice(choices: ['accept', 'dismiss', 'later'])]
    public string $action = 'later';
}
