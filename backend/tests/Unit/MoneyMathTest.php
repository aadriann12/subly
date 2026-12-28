<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\MissingExchangeRateException;
use App\Domain\Finance\MoneyMath;
use PHPUnit\Framework\TestCase;

final class MoneyMathTest extends TestCase
{
    public function testAnnualEquivalentIsTenPerMonth(): void
    {
        $sub = [
            'price' => '120',
            'currency' => 'EUR',
            'period' => 'year',
            'state' => 'active',
            'start' => '2024-01-31',
            'auto' => true,
            'archived' => false,
        ];

        self::assertSame('10.00', MoneyMath::normalizeTwoDecimals(MoneyMath::equivalent($sub, '2024-01-31', 'EUR', [])));
        self::assertSame('120.00', MoneyMath::normalizeTwoDecimals(MoneyMath::equivalent($sub, '2024-01-31', 'EUR', [], true)));
    }

    public function testTaxAndDiscount(): void
    {
        $sub = [
            'price' => '120',
            'discount' => '20',
            'until' => '2024-01-31',
            'tax' => '21',
        ];
        self::assertSame('121.00', MoneyMath::normalizeTwoDecimals(MoneyMath::gross($sub, '2024-01-31')));
        self::assertSame('145.20', MoneyMath::normalizeTwoDecimals(MoneyMath::gross($sub, '2024-02-01')));
    }

    public function testConvertRejectsMissingRateAndPaidValueUsesFrozenRate(): void
    {
        $payment = [
            'kind' => 'refund',
            'amount' => '12',
            'currency' => 'USD',
            'rates' => ['EUR' => '1', 'USD' => '1.2'],
        ];
        self::assertSame('-10.00', MoneyMath::normalizeTwoDecimals(MoneyMath::paidValue($payment, 'EUR')));

        $this->expectException(MissingExchangeRateException::class);
        MoneyMath::convert('1', 'GBP', 'EUR', []);
    }

    public function testSplitCentsIsExactAndDeterministic(): void
    {
        $split = MoneyMath::splitCents(100, ['c', 'a', 'b']);
        self::assertSame(['a' => 34, 'b' => 33, 'c' => 33], $split);
        self::assertSame(100, array_sum($split));
    }
}
