<?php

declare(strict_types=1);

namespace App\Security\EventSubscriber;

use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class WriteThrottleSubscriber implements EventSubscriberInterface
{
    private const MAX_WRITES_PER_MINUTE = 60;

    public function __construct(
        private readonly Security $security,
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Se ejecuta después del firewall de seguridad (prioridad 8).
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 5],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (
            !str_starts_with($path, '/api/v1')
            || str_starts_with($path, '/api/v1/cron')
            || \in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
        ) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof AuthenticatedUser || $user->id === 'system:cron') {
            return;
        }

        $count = (int) $this->connection->fetchOne(
            <<<'SQL'
            INSERT INTO sc.throttle(uid, minute, n)
            VALUES (:uid, date_trunc('minute', now()), 1)
            ON CONFLICT (uid, minute) DO UPDATE SET n = sc.throttle.n + 1
            RETURNING n
            SQL,
            ['uid' => $user->id],
        );

        if ($count > self::MAX_WRITES_PER_MINUTE) {
            $event->setResponse(new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Too Many Requests',
                'status' => Response::HTTP_TOO_MANY_REQUESTS,
                'detail' => 'Has superado el límite de 60 escrituras por minuto.',
            ], Response::HTTP_TOO_MANY_REQUESTS, [
                'Content-Type' => 'application/problem+json',
                'Cache-Control' => 'private, no-store',
                'Retry-After' => '60',
            ]));
        }
    }
}
