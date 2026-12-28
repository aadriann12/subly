<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BudgetSaveProcessor;
use App\State\Provider\BudgetCollectionProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Budget',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/budgets',
            openapi: new Operation(tags: ['Presupuestos'], summary: 'Lista presupuestos e histórico mensual'),
            provider: BudgetCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/budgets',
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Presupuestos'], summary: 'Crea un presupuesto o registro histórico'),
            processor: BudgetSaveProcessor::class,
        ),
        new Put(
            uriTemplate: '/v1/budgets/{id}',
            read: false,
            denormalizationContext: ['api_platform_input_class' => self::class],
            openapi: new Operation(tags: ['Presupuestos'], summary: 'Actualiza un presupuesto existente'),
            processor: BudgetSaveProcessor::class,
        ),
    ],
)]
final class BudgetResource
{
    #[ApiProperty(identifier: true)]
    #[Assert\NotBlank]
    #[Assert\Uuid]
    public string $id = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $category = '';

    #[Assert\NotBlank]
    #[SublyAssert\MoneyString]
    public string $amount = '0';

    #[Assert\NotBlank]
    #[SublyAssert\CivilDateString]
    public string $date = '';
}
