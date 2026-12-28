<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\CronRemindersProcessor;

#[ApiResource(
    shortName: 'Cron',
    operations: [
        new Post(
            uriTemplate: '/v1/cron/reminders',
            uriVariables: [],
            read: false,
            deserialize: false,
            openapi: new Operation(
                tags: ['Sistema'],
                summary: 'Ejecuta limpieza de archivos, purgas, generación de avisos y reintentos (ROLE_CRON)',
                security: [['CronBearer' => []]],
            ),
            processor: CronRemindersProcessor::class,
        ),
    ],
)]
final class CronCommand
{
}
