<?php

declare(strict_types=1);

namespace App\Security\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class ProductionSecurityGuardSubscriber implements EventSubscriberInterface
{
    private const MIN_SECRET_LENGTH = 32;

    /** @var list<string> */
    private const INSECURE_MARKERS = [
        'dev-only-change-in-env-local',
        'dev-only',
        'test-only-not-for-prod',
        'test-only',
        'change-me',
        'changeme',
        'test-secret',
        'placeholder',
        'example',
        'your-secret',
    ];

    public function __construct(
        private string $environment,
        private string $appSecret,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 260],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || $this->environment !== 'prod') {
            return;
        }

        $path = $event->getRequest()->getPathInfo();
        if (!str_starts_with($path, '/api/v1') || $path === '/api/v1/health') {
            return;
        }

        if (!$this->isSecretAcceptable($this->appSecret)) {
            $event->setResponse(new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Service Unavailable',
                'status' => Response::HTTP_SERVICE_UNAVAILABLE,
                'detail' => 'Configuración de seguridad incompleta en el servidor.',
            ], Response::HTTP_SERVICE_UNAVAILABLE, [
                'Content-Type' => 'application/problem+json',
                'Cache-Control' => 'private, no-store',
            ]));
        }
    }

    private function isSecretAcceptable(string $secret): bool
    {
        $trimmed = trim($secret);
        if ($trimmed === '' || \strlen($trimmed) < self::MIN_SECRET_LENGTH) {
            return false;
        }

        $lower = strtolower($trimmed);
        foreach (self::INSECURE_MARKERS as $marker) {
            if (str_contains($lower, $marker)) {
                return false;
            }
        }

        return true;
    }
}
