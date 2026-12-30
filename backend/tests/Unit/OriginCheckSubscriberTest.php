<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\EventSubscriber\OriginCheckSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class OriginCheckSubscriberTest extends TestCase
{
    public function testFallsBackToAppUrlWhenAllowedOriginsEmpty(): void
    {
        $subscriber = new OriginCheckSubscriber('', true, 'https://subly.es/');

        $allowed = $this->createWriteEvent('https://subly.es');
        $subscriber->onKernelRequest($allowed);
        self::assertNull($allowed->getResponse());

        $denied = $this->createWriteEvent('https://evil.example');
        $subscriber->onKernelRequest($denied);
        self::assertNotNull($denied->getResponse());
        self::assertSame(403, $denied->getResponse()->getStatusCode());
    }

    public function testExplicitAllowedOriginsTakesPrecedenceOverAppUrl(): void
    {
        $subscriber = new OriginCheckSubscriber('https://allowed.example/', true, 'https://fallback.example');

        $explicit = $this->createWriteEvent('https://allowed.example');
        $subscriber->onKernelRequest($explicit);
        self::assertNull($explicit->getResponse());

        $fallback = $this->createWriteEvent('https://fallback.example');
        $subscriber->onKernelRequest($fallback);
        self::assertNotNull($fallback->getResponse());
        self::assertSame(403, $fallback->getResponse()->getStatusCode());
    }

    private function createWriteEvent(string $origin): RequestEvent
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/api/v1/subscriptions', 'POST', server: ['HTTP_ORIGIN' => $origin]);

        return new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
