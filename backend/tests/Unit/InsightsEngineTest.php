<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\InsightsEngine;
use App\Domain\Finance\MoneyMath;
use PHPUnit\Framework\TestCase;

final class InsightsEngineTest extends TestCase
{
    public function testOneCompatibleAlternativeAndOneRetainedPerDuplicateGroup(): void
    {
        $base = [
            'id' => '11111111-1111-4111-8111-111111111111',
            'name' => 'Test',
            'price' => '100',
            'individual' => '10',
            'currency' => 'EUR',
            'period' => 'monthly',
            'state' => 'active',
            'start' => '2024-01-31',
            'next' => '2024-01-31',
            'usage' => 'low',
            'shareable' => true,
            'auto' => true,
            'archived' => false,
            'category' => 'Tools',
        ];
        $book = [
            'settings' => BackupValidator::defaultSettings(),
            'subscriptions' => [
                $base,
                array_merge($base, ['id' => '22222222-2222-4222-8222-222222222222', 'name' => ' test ', 'individual' => '20']),
                array_merge($base, ['id' => '33333333-3333-4333-8333-333333333333', 'name' => 'TEST', 'individual' => '30']),
            ],
            'payments' => [],
            'subscription_events' => [],
            'savings_recommendations' => [],
        ];

        $tips = InsightsEngine::insights($book, '2024-01-31', []);
        $duplicates = array_filter($tips, static fn (array $t): bool => $t['code'] === 'duplicate');
        self::assertCount(3, $duplicates);
        self::assertSame('50.00', MoneyMath::normalizeTwoDecimals(InsightsEngine::potentialSavings($book, '2024-01-31', $tips)));
    }

    public function testMissingFxDoesNotSuppressRemindersAndDeduplicatesDays(): void
    {
        $book = [
            'settings' => BackupValidator::defaultSettings(),
            'subscriptions' => [[
                'id' => '11111111-1111-4111-8111-111111111111',
                'name' => 'USD Sub',
                'price' => '10',
                'currency' => 'USD',
                'period' => 'monthly',
                'state' => 'active',
                'start' => '2024-01-31',
                'next' => '2024-01-31',
                'days' => '0,0',
                'auto' => true,
                'archived' => false,
            ]],
            'payments' => [],
            'subscription_events' => [],
        ];

        $notices = InsightsEngine::notices($book, '2024-01-31', []);
        self::assertCount(1, $notices);
    }
}
