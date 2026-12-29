<?php

declare(strict_types=1);

namespace App\Security\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class OriginCheckSubscriber implements EventSubscriberInterface
{
    /** @var list<string> */
    private readonly array $allowedOrigins;

    public function __construct(
        string $allowedOriginsCsv,
        private readonly bool $enforceOrigin,
        string $appUrl = '',
    ) {
        $origins = [];
        foreach (explode(',', $allowedOriginsCsv) as $item) {
            $trimmed = rtrim(trim($item), '/');
            if ($trimmed !== '') {
                $origins[] = $trimmed;
            }
        }
        if ($origins === []) {
            $fallback = rtrim(trim($appUrl), '/');
            if ($fallback !== '') {
                $origins[] = $fallback;
            }
        }
        $this->allowedOrigins = $origins;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 250],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/v1') || str_starts_with($path, '/api/v1/cron')) {
            return;
        }
        if (\in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $origin = $request->headers->get('Origin');
        if ($origin === null || $origin === '') {
            if ($this->enforceOrigin) {
                $event->setResponse($this->forbidden());
            }

            return;
        }

        if (!\in_array(rtrim($origin, '/'), $this->allowedOrigins, true)) {
            $event->setResponse($this->forbidden());
        }
    }

    private function forbidden(): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Forbidden',
            'status' => Response::HTTP_FORBIDDEN,
            'detail' => 'Origen de escritura no permitido.',
        ], Response::HTTP_FORBIDDEN, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }
}
