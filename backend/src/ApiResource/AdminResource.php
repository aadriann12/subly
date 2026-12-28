<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\AdminActionProcessor;
use App\State\Provider\AdminOverviewProvider;

#[ApiResource(
    shortName: 'Admin',
    operations: [
        new Get(
            uriTemplate: '/v1/admin/overview',
            uriVariables: [],
            openapi: new Operation(tags: ['Administración'], summary: 'Resumen administrativo y agregados sin finanzas ajenas (ROLE_ADMIN)'),
            provider: AdminOverviewProvider::class,
        ),
        new Patch(
            uriTemplate: '/v1/admin/users/{id}/suspend',
            read: false,
            defaults: ['_admin_action' => 'suspend'],
            openapi: new Operation(tags: ['Administración'], summary: 'Suspende o reactiva otra cuenta (prohibido suspenderse a sí mismo)'),
            processor: AdminActionProcessor::class,
        ),
        new Patch(
            uriTemplate: '/v1/admin/reports/{id}/resolve',
            read: false,
            defaults: ['_admin_action' => 'resolve'],
            openapi: new Operation(tags: ['Administración'], summary: 'Marca una incidencia como resuelta'),
            processor: AdminActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/admin/categories',
            uriVariables: [],
            read: false,
            defaults: ['_admin_action' => 'category'],
            openapi: new Operation(tags: ['Administración'], summary: 'Añade una categoría predeterminada'),
            processor: AdminActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/admin/providers',
            uriVariables: [],
            read: false,
            defaults: ['_admin_action' => 'provider'],
            openapi: new Operation(tags: ['Administración'], summary: 'Crea o actualiza un proveedor en el catálogo'),
            processor: AdminActionProcessor::class,
        ),
        new Put(
            uriTemplate: '/v1/admin/feature-flags/{name}',
            read: false,
            defaults: ['_admin_action' => 'flag'],
            openapi: new Operation(tags: ['Administración'], summary: 'Activa o desactiva una bandera (stats, groups, saving, files)'),
            processor: AdminActionProcessor::class,
        ),
    ],
)]
final class AdminResource
{
    public ?bool $suspended = null;
    public ?bool $enabled = null;
    public ?string $name = null;
    public ?string $domain = null;
    public ?string $category = null;
    public ?int $revision = null;

    /** @var list<array<string, mixed>> */
    public array $profiles = [];
    /** @var list<array<string, mixed>> */
    public array $jobs = [];
    /** @var list<array<string, mixed>> */
    public array $reports = [];
    /** @var list<array<string, mixed>> */
    public array $audit_logs = [];
    /** @var array<string, mixed> */
    public array $stats = [];
    /** @var list<array<string, mixed>> */
    public array $signups = [];
}
