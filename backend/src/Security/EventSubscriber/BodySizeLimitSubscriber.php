<?php

declare(strict_types=1);

namespace App\Security\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class BodySizeLimitSubscriber implements EventSubscriberInterface
{
    private const MAX_FILE_BYTES = 2097152;
    private const MAX_API_BYTES = 4000000;

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 240],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/v1') || \in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $max = str_starts_with($path, '/api/v1/files/') ? self::MAX_FILE_BYTES : self::MAX_API_BYTES;
        $contentLength = $request->headers->get('Content-Length');
        if ($contentLength !== null && (int) $contentLength > $max) {
            $event->setResponse($this->tooLarge($max));

            return;
        }

        $content = $request->getContent();
        if (\strlen($content) > $max) {
            $event->setResponse($this->tooLarge($max));
        }
    }

    private function tooLarge(int $max): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Payload Too Large',
            'status' => Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
            'detail' => sprintf('El tamaño del cuerpo excede el límite permitido (%d bytes).', $max),
        ], Response::HTTP_REQUEST_ENTITY_TOO_LARGE, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }
}
