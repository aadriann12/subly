<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\BackupPreviewProcessor;
use App\State\Processor\BackupRestoreProcessor;
use App\State\Provider\BackupExportProvider;

#[ApiResource(
    shortName: 'Backup',
    operations: [
        new Get(
            uriTemplate: '/v1/backup',
            uriVariables: [],
            openapi: new Operation(tags: ['Copias'], summary: 'Exporta el libro privado completo en formato JSON v1'),
            provider: BackupExportProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/backup/preview',
            uriVariables: [],
            openapi: new Operation(tags: ['Copias'], summary: 'Calcula el impacto y adjuntos bloqueados antes de restaurar'),
            processor: BackupPreviewProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/backup/restore',
            uriVariables: [],
            openapi: new Operation(tags: ['Copias'], summary: 'Restaura una copia JSON v1 de forma transaccional protegiendo adjuntos'),
            processor: BackupRestoreProcessor::class,
        ),
    ],
)]
final class BackupResource
{
    public ?int $version = 1;
    /** @var list<array<string, mixed>> */
    public array $subscriptions = [];
    /** @var list<array<string, mixed>> */
    public array $payments = [];
    /** @var list<array<string, mixed>> */
    public array $subscription_events = [];
    /** @var list<array<string, mixed>> */
    public array $payment_methods = [];
    /** @var list<array<string, mixed>> */
    public array $budgets = [];
    /** @var list<array<string, mixed>> */
    public array $savings_recommendations = [];
    /** @var array<string, mixed> */
    public array $settings = [];
}
