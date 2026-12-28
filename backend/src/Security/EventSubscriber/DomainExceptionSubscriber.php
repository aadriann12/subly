<?php

declare(strict_types=1);

namespace App\Security\EventSubscriber;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainForbiddenException;
use App\Domain\Exception\DomainValidationException;
use App\Domain\Exception\MissingExchangeRateException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class DomainExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 10],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!str_starts_with($path, '/api/v1')) {
            return;
        }

        $throwable = $event->getThrowable();
        $mapped = match (true) {
            $throwable instanceof DomainForbiddenException => [
                Response::HTTP_FORBIDDEN,
                'Forbidden',
                $throwable->getMessage() ?: 'Operación no permitida.',
            ],
            $throwable instanceof DomainConflictException => [
                Response::HTTP_CONFLICT,
                'Conflict',
                $throwable->getMessage(),
            ],
            $throwable instanceof UniqueConstraintViolationException => [
                Response::HTTP_CONFLICT,
                'Conflict',
                'El registro ya existe o entra en conflicto con el estado actual.',
            ],
            $throwable instanceof DomainValidationException,
            $throwable instanceof MissingExchangeRateException => [
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'Unprocessable Entity',
                $throwable->getMessage(),
            ],
            default => null,
        };

        if ($mapped === null) {
            return;
        }

        [$status, $title, $detail] = $mapped;

        $event->setResponse(new JsonResponse([
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
        ], $status, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']));
    }
}
