<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Component\Uid\Uuid;

final class PaymentAndRefundApiTest extends PostgresTestCase
{
    public function testConfirmedChargeDuplicateRejectionAndPartialRefund(): void
    {
        $user = $this->createTestUser('Alice');
        $sub = $this->sampleSubscription([
            'price' => '100',
            'currency' => 'USD',
            'category' => 'OriginalCat',
            'provider' => 'OriginalProv',
            'start' => '2025-01-01',
            'next' => '2025-01-01',
        ]);

        $this->apiRequest('POST', '/api/v1/subscriptions', $user['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);

        $paid = [
            'id' => strtolower(Uuid::v4()->toRfc4122()),
            'sub' => $sub['id'],
            'kind' => 'paid',
            'due' => '2025-01-01',
            'date' => '2025-01-01',
            'amount' => '10.00',
            'currency' => 'USD',
            'rates' => ['EUR' => '1', 'USD' => '1.25'],
            'rateDate' => '2025-01-01',
            'method' => 'Visa',
            'provider' => 'OriginalProv',
            'category' => 'OriginalCat',
        ];
        $this->apiRequest('POST', '/api/v1/payments', $user['token'], $paid, 1);
        self::assertResponseStatusCodeSame(201);

        // Cobro duplicado en el mismo vencimiento -> 409.
        $dup = array_merge($paid, ['id' => strtolower(Uuid::v4()->toRfc4122())]);
        $this->apiRequest('POST', '/api/v1/payments', $user['token'], $dup, 2);
        self::assertResponseStatusCodeSame(409);

        // Reembolso parcial preserva metadatos originales.
        $refund = array_merge($paid, [
            'id' => strtolower(Uuid::v4()->toRfc4122()),
            'kind' => 'refund',
            'amount' => '6.01',
            'category' => 'Tampered',
        ]);
        $this->apiRequest('POST', '/api/v1/payments', $user['token'], $refund, 2);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('OriginalCat', $this->decodeResponse()['category'] ?? null);

        // Sobre-reembolso -> 409.
        $over = array_merge($refund, [
            'id' => strtolower(Uuid::v4()->toRfc4122()),
            'amount' => '4.00',
        ]);
        $this->apiRequest('POST', '/api/v1/payments', $user['token'], $over, 3);
        self::assertResponseStatusCodeSame(409);
    }
}
