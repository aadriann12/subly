<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\EventSubscriber\ProductionSecurityGuardSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ProductionSecurityGuardSubscriberTest extends TestCase
{
    #[DataProvider('provideWeakSecrets')]
    public function testBlocksWeakOrPlaceholderSecretsInProdExceptHealth(string $secret): void
    {
        $subscriber = new ProductionSecurityGuardSubscriber('prod', $secret);

        $workspaceEvent = $this->createEvent('/api/v1/workspace');
        $subscriber->onKernelRequest($workspaceEvent);
        $response = $workspaceEvent->getResponse();
        self::assertNotNull($response);
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $healthEvent = $this->createEvent('/api/v1/health');
        $subscriber->onKernelRequest($healthEvent);
        self::assertNull($healthEvent->getResponse());

        $healthSubpathEvent = $this->createEvent('/api/v1/health/details');
        $subscriber->onKernelRequest($healthSubpathEvent);
        self::assertNotNull($healthSubpathEvent->getResponse());
        self::assertSame(503, $healthSubpathEvent->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideWeakSecrets(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['                                        '];
        yield 'too short' => ['0123456789abcdef0123456789abcde'];
        yield 'dev placeholder' => ['dev-only-change-in-env-local'];
        yield 'padded dev placeholder' => ['dev-only-change-in-env-local-0123456789abcdef'];
        yield 'change-me marker' => ['please-change-me-0123456789abcdef0123456789'];
        yield 'test-secret marker' => ['test-secret-0123456789abcdef0123456789'];
        yield 'test-only marker' => ['test-only-not-for-prod-0123456789abcdef'];
    }

    public function testAllowsStrongSecretInProdAndWeakSecretInDevOrTest(): void
    {
        $strong = bin2hex(random_bytes(32));
        $prodSubscriber = new ProductionSecurityGuardSubscriber('prod', $strong);
        $prodEvent = $this->createEvent('/api/v1/workspace');
        $prodSubscriber->onKernelRequest($prodEvent);
        self::assertNull($prodEvent->getResponse());

        foreach (['dev', 'test'] as $env) {
            $nonProdSubscriber = new ProductionSecurityGuardSubscriber($env, '');
            $event = $this->createEvent('/api/v1/workspace');
            $nonProdSubscriber->onKernelRequest($event);
            self::assertNull($event->getResponse());
        }
    }

    public function testIgnoresSubRequests(): void
    {
        $subscriber = new ProductionSecurityGuardSubscriber('prod', '');
        $event = $this->createEvent('/api/v1/workspace', HttpKernelInterface::SUB_REQUEST);
        $subscriber->onKernelRequest($event);
        self::assertNull($event->getResponse());
    }

    private function createEvent(string $path, int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $kernel = $this->createStub(HttpKernelInterface::class);

        return new RequestEvent($kernel, Request::create($path, 'GET'), $type);
    }
}
