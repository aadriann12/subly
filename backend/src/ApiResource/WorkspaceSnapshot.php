<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\WorkspaceProvider;

#[ApiResource(
    shortName: 'Workspace',
    operations: [
        new Get(
            uriTemplate: '/v1/workspace',
            uriVariables: [],
            openapi: new Operation(
                tags: ['Espacio'],
                summary: 'Snapshot completo y consistente del espacio privado (REPEATABLE READ + RLS)',
            ),
            provider: WorkspaceProvider::class,
        ),
    ],
)]
final class WorkspaceSnapshot
{
    public string $uid = '';
    public int $revision = 0;
    public bool $admin = false;
    public string $plan = 'Free';
    /** @var array<string, mixed> */
    public array $settings = [];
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
    /** @var list<array<string, mixed>> */
    public array $groups = [];
    /** @var list<array<string, mixed>> */
    public array $group_members = [];
    /** @var list<array<string, mixed>> */
    public array $shared_subscriptions = [];
    /** @var list<array<string, mixed>> */
    public array $contributions = [];
    /** @var list<array<string, mixed>> */
    public array $providers = [];
    /** @var list<array<string, mixed>> */
    public array $defaults = [];
    /** @var list<array<string, mixed>> */
    public array $feature_flags = [];
    /** @var list<array<string, mixed>> */
    public array $notifications = [];
    /** @var list<array<string, mixed>> */
    public array $attachments = [];
    /** @var list<array<string, mixed>> */
    public array $plans = [];
    /** @var array<string, mixed> */
    public array $metrics = [];
}
