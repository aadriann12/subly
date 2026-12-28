<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Provider\CalendarEventsProvider;

#[ApiResource(
    shortName: 'CalendarEvents',
    operations: [
        new Get(
            uriTemplate: '/v1/calendar/events',
            uriVariables: [],
            openapi: new Operation(
                tags: ['Calendario'],
                summary: 'Lista cobros previstos e hitos en un rango civil (?from=YYYY-MM-DD&to=YYYY-MM-DD)',
            ),
            provider: CalendarEventsProvider::class,
        ),
    ],
)]
final class CalendarEventsResult
{
    public string $from = '';
    public string $to = '';
    /** @var list<array<string, mixed>> */
    public array $events = [];
}
