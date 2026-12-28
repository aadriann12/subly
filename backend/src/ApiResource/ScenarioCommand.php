<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\ScenarioApplyProcessor;
use App\State\Processor\ScenarioSimulateProcessor;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Scenario',
    operations: [
        new Post(
            uriTemplate: '/v1/scenarios/simulate',
            uriVariables: [],
            openapi: new Operation(tags: ['Ahorro'], summary: 'Simula cambios en un escenario aislado sin modificar datos en vivo'),
            processor: ScenarioSimulateProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/scenarios/apply',
            uriVariables: [],
            openapi: new Operation(tags: ['Ahorro'], summary: 'Aplica únicamente las filas modificadas del escenario si no hay conflictos'),
            processor: ScenarioApplyProcessor::class,
        ),
    ],
)]
final class ScenarioCommand
{
    /** @var list<array<string, mixed>> */
    #[Assert\Count(max: 500)]
    public array $edits = [];

    /** @var array<string, string>|null */
    public ?array $rates = null;

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $rateDate = '';

    public ?int $revision = null;
}
