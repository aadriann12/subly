<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class SubscriptionApiTest extends PostgresTestCase
{
    public function testCrudOptimisticConcurrencyEventsAndSafeCsvExport(): void
    {
        $user = $this->createTestUser('Alice');
        $sub = $this->sampleSubscription(['name' => '=1+1', 'price' => '120', 'period' => 'year']);

        // Create con revisión inicial 0 -> pasa a 1.
        $this->apiRequest('POST', '/api/v1/subscriptions', $user['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('1', $this->client->getResponse()->headers->get('X-Subly-Revision'));

        // Escritura obsoleta con revisión 0 -> 409 Conflict.
        $this->apiRequest('PUT', '/api/v1/subscriptions/'.$sub['id'], $user['token'], array_merge($sub, ['price' => '150']), 0);
        self::assertResponseStatusCodeSame(409);

        // Actualización válida con revisión 1 -> registra evento price 120 -> 150.
        $this->apiRequest('PUT', '/api/v1/subscriptions/'.$sub['id'], $user['token'], array_merge($sub, ['price' => '150']), 1);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('2', $this->client->getResponse()->headers->get('X-Subly-Revision'));

        // Snapshot consistente refleja equivalente mensual 12.50 EUR y el evento de cambio.
        $this->apiRequest('GET', '/api/v1/workspace', $user['token']);
        self::assertResponseStatusCodeSame(200);
        $ws = $this->decodeResponse();
        self::assertSame('12.50', $ws['metrics']['monthlyEquivalent'] ?? null);
        self::assertCount(1, $ws['subscription_events'] ?? []);
        self::assertSame('price', $ws['subscription_events'][0]['action'] ?? null);

        // Exportación CSV neutraliza fórmulas.
        $this->client->request('GET', '/api/v1/subscriptions/export.csv', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$user['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString("'=1+1", (string) $this->client->getResponse()->getContent());

        // Borrado en cascada.
        $this->apiRequest('DELETE', '/api/v1/subscriptions/'.$sub['id'], $user['token'], revision: 2);
        self::assertResponseStatusCodeSame(204);
    }

    public function testRejectsCardNumberInSubscriptionName(): void
    {
        $user = $this->createTestUser('Alice');
        $this->apiRequest('POST', '/api/v1/subscriptions', $user['token'], $this->sampleSubscription([
            'name' => '4111 2222 3333 4444',
        ]), 0);
        self::assertResponseStatusCodeSame(422);
    }
}
