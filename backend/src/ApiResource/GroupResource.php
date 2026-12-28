<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\GroupActionProcessor;
use App\State\Provider\GroupOverviewProvider;

#[ApiResource(
    shortName: 'Group',
    operations: [
        new Get(
            uriTemplate: '/v1/groups',
            uriVariables: [],
            openapi: new Operation(tags: ['Grupos'], summary: 'Lista grupos, miembros, repartos y aportaciones visibles bajo RLS'),
            provider: GroupOverviewProvider::class,
        ),
        new Post(
            uriTemplate: '/v1/groups',
            uriVariables: [],
            defaults: ['_group_op' => 'create'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Crea un grupo compartido'),
            processor: GroupActionProcessor::class,
        ),
        new Delete(
            uriTemplate: '/v1/groups/{id}',
            read: false,
            defaults: ['_group_op' => 'delete'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Elimina un grupo (solo propietario)'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/groups/{id}/invitations',
            read: false,
            defaults: ['_group_op' => 'invite'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Genera una invitación de un solo uso (en BD solo se guarda SHA-256)'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/group-invitations/accept',
            uriVariables: [],
            read: false,
            defaults: ['_group_op' => 'accept'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Acepta y consume una invitación de grupo'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/group-invitations/reject',
            uriVariables: [],
            read: false,
            defaults: ['_group_op' => 'reject'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Rechaza y consume una invitación de grupo'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/groups/{id}/shared-subscriptions',
            read: false,
            defaults: ['_group_op' => 'share'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Publica un reparto exacto en céntimos enteros en el grupo'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/groups/{id}/contributions',
            read: false,
            defaults: ['_group_op' => 'pay'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Registra una aportación de un miembro del grupo'),
            processor: GroupActionProcessor::class,
        ),
        new Delete(
            uriTemplate: '/v1/groups/{id}/members/{memberId}',
            read: false,
            defaults: ['_group_op' => 'remove'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Retira a un miembro o abandona el grupo'),
            processor: GroupActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/v1/groups/{id}/members/{memberId}/notify',
            read: false,
            defaults: ['_group_op' => 'notify'],
            openapi: new Operation(tags: ['Grupos'], summary: 'Envía un aviso interno al miembro sobre aportaciones'),
            processor: GroupActionProcessor::class,
        ),
    ],
)]
final class GroupResource
{
    public ?string $name = null;
    public ?string $token = null;
    public ?string $share = null;
    public ?string $member = null;
    public ?string $currency = null;
    public ?int $amount = null;
    /** @var array<string, int>|null */
    public ?array $shares = null;
    public ?int $revision = null;

    /** @var list<array<string, mixed>> */
    public array $groups = [];
    /** @var list<array<string, mixed>> */
    public array $group_members = [];
    /** @var list<array<string, mixed>> */
    public array $shared_subscriptions = [];
    /** @var list<array<string, mixed>> */
    public array $contributions = [];
}
