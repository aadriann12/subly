<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class ScenarioAndInsightsApiTest extends PostgresTestCase
{
    public function testInsightsSimulationDoesNotMutateAndApplyDetectsConflict(): void
    {
        $user = $this->createTestUser('Alice');
        $sub = $this->sampleSubscription([
            'name' => 'Stream',
            'price' => '20',
            'period' => 'monthly',
            'usage' => 'low',
            'shareable' => true,
        ]);
        $this->apiRequest('POST', '/api/v1/subscriptions', $user['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);

        // Insights devuelve recomendación lowUse + ahorro potencial de 20 EUR/mes.
        $this->apiRequest('GET', '/api/v1/insights', $user['token']);
        self::assertResponseStatusCodeSame(200);
        $insights = $this->decodeResponse();
        self::assertSame('20.00', $insights['potentialMonthly'] ?? null);

        // Simulación pura: reduce precio de 20 a 5, sin mutar BD.
        $draft = array_merge($sub, ['price' => '5']);
        $this->apiRequest('POST', '/api/v1/scenarios/simulate', $user['token'], [
            'edits' => [['original' => $sub, 'draft' => $draft]],
        ]);
        self::assertResponseStatusCodeSame(200);
        $sim = $this->decodeResponse();
        self::assertSame('20.00', $sim['before'] ?? null);
        self::assertSame('5.00', $sim['after'] ?? null);
        self::assertSame('15.00', $sim['diff'] ?? null);

        $this->apiRequest('GET', '/api/v1/subscriptions/'.$sub['id'], $user['token']);
        self::assertSame('20', $this->decodeResponse()['price'] ?? null);

        // Aplicar con conflicto (original desfasado) -> 409.
        $this->apiRequest('POST', '/api/v1/scenarios/apply', $user['token'], [
            'edits' => [['original' => array_merge($sub, ['notes' => 'stale']), 'draft' => $draft]],
        ], 1);
        self::assertResponseStatusCodeSame(409);

        // Aplicar válido -> persiste 5 y crea evento.
        $this->apiRequest('POST', '/api/v1/scenarios/apply', $user['token'], [
            'edits' => [['original' => $sub, 'draft' => $draft]],
        ], 1);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('GET', '/api/v1/subscriptions/'.$sub['id'], $user['token']);
        self::assertSame('5', $this->decodeResponse()['price'] ?? null);
    }
}
