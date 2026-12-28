<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\PaymentLedger;
use PHPUnit\Framework\TestCase;

final class PaymentLedgerTest extends TestCase
{
    public function testPartialRefundUsesOriginalMetadataAndBlocksOverRefund(): void
    {
        $sub = [
            'id' => '11111111-1111-4111-8111-111111111111',
            'currency' => 'USD',
            'provider' => 'OriginalProvider',
            'category' => 'Original',
            'method' => 'Visa',
        ];
        $charge = [
            'id' => '22222222-2222-4222-8222-222222222222',
            'sub' => $sub['id'],
            'kind' => 'paid',
            'due' => '2024-01-31',
            'date' => '2024-01-31',
            'amount' => '0.30',
            'currency' => 'USD',
            'rates' => ['EUR' => '1', 'USD' => '1.2'],
            'rateDate' => '2024-01-31',
            'provider' => 'OriginalProvider',
            'category' => 'Original',
            'method' => 'Visa',
        ];
        $book = [
            'subscriptions' => [$sub],
            'payments' => [$charge],
            'settings' => array_merge(BackupValidator::defaultSettings(), ['zone' => 'UTC']),
        ];
        $now = new \DateTimeImmutable('2024-02-15T12:00:00Z');

        $refund = PaymentLedger::recordPayment($book, [
            'id' => '33333333-3333-4333-8333-333333333333',
            'sub' => $sub['id'],
            'kind' => 'refund',
            'due' => '2024-01-31',
            'date' => '2024-02-01',
            'amount' => '0.10',
            'currency' => 'USD',
            'rates' => ['EUR' => '1', 'USD' => '2'],
            'rateDate' => '2024-02-01',
            'provider' => 'Tampered',
            'category' => 'Tampered',
            'method' => 'Tampered',
        ], $now);

        self::assertSame('Original', $refund['category']);
        self::assertSame('OriginalProvider', $refund['provider']);
        $book['payments'][] = $refund;

        $remaining = PaymentLedger::refundable($book['payments'], $sub['id']);
        self::assertNotNull($remaining);
        self::assertSame('0.20', $remaining[0]['remaining']);

        $this->expectException(DomainConflictException::class);
        PaymentLedger::recordPayment($book, [
            'id' => '44444444-4444-4444-8444-444444444444',
            'sub' => $sub['id'],
            'kind' => 'refund',
            'due' => '2024-01-31',
            'date' => '2024-02-01',
            'amount' => '0.21',
            'currency' => 'USD',
            'rates' => ['EUR' => '1', 'USD' => '1.2'],
            'rateDate' => '2024-02-01',
        ], $now);
    }

    public function testDuplicateChargeAndMissingFxRejected(): void
    {
        $book = [
            'subscriptions' => [['id' => '11111111-1111-4111-8111-111111111111', 'currency' => 'USD']],
            'payments' => [],
            'settings' => BackupValidator::defaultSettings(),
        ];
        $this->expectException(DomainConflictException::class);
        PaymentLedger::recordPayment($book, [
            'id' => '22222222-2222-4222-8222-222222222222',
            'sub' => '11111111-1111-4111-8111-111111111111',
            'kind' => 'paid',
            'due' => '2024-01-31',
            'date' => '2024-01-31',
            'amount' => '10',
            'currency' => 'USD',
            'rates' => ['EUR' => '1'],
            'rateDate' => '',
        ], new \DateTimeImmutable('2024-02-01T00:00:00Z'));
    }
}
