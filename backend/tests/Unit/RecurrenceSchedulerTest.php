<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Finance\RecurrenceScheduler;
use PHPUnit\Framework\TestCase;

final class RecurrenceSchedulerTest extends TestCase
{
    /** @return array<string, mixed> */
    private function baseSub(): array
    {
        return [
            'id' => '11111111-1111-4111-8111-111111111111',
            'name' => 'Test',
            'price' => '120',
            'currency' => 'EUR',
            'period' => 'monthly',
            'state' => 'active',
            'start' => '2024-01-31',
            'next' => '2024-01-31',
            'end' => '',
            'trial' => '',
            'auto' => true,
            'archived' => false,
            'interval' => 1,
        ];
    }

    public function testThirtyFirstAndLeapYear(): void
    {
        self::assertSame(
            ['2024-01-31', '2024-02-29', '2024-03-31', '2024-04-30'],
            RecurrenceScheduler::schedule($this->baseSub(), '2024-01-31', '2024-04-30'),
        );
    }

    public function testAnnualSingleChargeAndStateRules(): void
    {
        $annual = array_merge($this->baseSub(), ['period' => 'year']);
        self::assertCount(1, RecurrenceScheduler::schedule($annual, '2024-01-31', '2024-12-31'));

        self::assertSame([], RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['state' => 'paused']), '2024-01-31', '2025-01-01'));
        self::assertSame([], RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['state' => 'trial', 'trial' => '2024-03-01']), '2024-01-31', '2024-02-29'));
        self::assertSame([], RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['state' => 'ending', 'end' => '2024-01-31']), '2024-01-31', '2024-01-31'));
        self::assertSame([], RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['period' => 'prepaid', 'end' => '2024-01-31']), '2024-01-31', '2024-01-31'));
    }

    public function testEarlyPaymentSuppressesOnlyMatchingDueDate(): void
    {
        $paid = [['sub' => '11111111-1111-4111-8111-111111111111', 'kind' => 'paid', 'due' => '2024-01-31']];
        self::assertSame(['2024-02-29'], RecurrenceScheduler::schedule($this->baseSub(), '2024-01-31', '2024-02-29', $paid));
    }

    public function testWeeklyCustomOnceAndMultiYearBound(): void
    {
        self::assertCount(5, RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['period' => 'weekly']), '2024-01-31', '2024-02-29'));
        self::assertCount(3, RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['period' => 'custom', 'interval' => 10]), '2024-01-31', '2024-02-29'));
        self::assertCount(1, RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['period' => 'once']), '2024-01-31', '2024-02-29'));
        self::assertCount(3, RecurrenceScheduler::schedule(array_merge($this->baseSub(), ['period' => 'years', 'interval' => 3650]), '2024-01-31', '9999-12-31'));
    }
}
