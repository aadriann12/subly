<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Infrastructure\Notification\ReminderJobRunner;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<mixed, JsonResponse>
 */
final readonly class CronRemindersProcessor implements ProcessorInterface
{
    public function __construct(
        private ReminderJobRunner $runner,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        return new JsonResponse($this->runner->run(), Response::HTTP_OK);
    }
}
