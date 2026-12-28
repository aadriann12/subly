<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Finance\ScenarioSimulator;
use PHPUnit\Framework\TestCase;

final class ScenarioSimulatorTest extends TestCase
{
    /** @return array<string, mixed> */
    private function sub(): array
    {
        return [
            'id' => '11111111-1111-4111-8111-111111111111',
            'name' => 'Test',
            'price' => '120.01',
            'annual' => '1200',
            'discount' => '5',
            'individual' => '50',
            'tax' => '21',
            'currency' => 'EUR',
            'period' => 'monthly',
            'state' => 'active',
            'start' => '2024-01-31',
            'next' => '2024-01-31',
            'end' => '',
            'deadline' => '',
            'trial' => '',
            'until' => '',
            'category' => 'Otros',
            'provider' => '',
            'interval' => 1,
            'auto' => true,
            'archived' => false,
            'method' => '',
            'account' => '',
            'plan' => '',
            'notes' => '',
            'description' => '',
            'tags' => '',
            'people' => '',
            'usage' => 'unknown',
            'rating' => 0,
            'url' => '',
            'days' => '',
            'shareable' => false,
        ];
    }

    public function testCurrencyConversionAvoidsCumulativeRoundingAndPreservesTax(): void
    {
        $original = $this->sub();
        $rates = ['EUR' => '1', 'USD' => '1.2', 'GBP' => '0.8'];
        $usd = ScenarioSimulator::changeCurrency(['original' => $original, 'draft' => $original], 'USD', $rates, '2024-01-31', '2024-01-31');
        self::assertSame('USD', $usd['draft']['currency']);
        self::assertSame('144.01', $usd['draft']['price']);
        self::assertSame('1440.00', $usd['draft']['annual']);
        self::assertSame('6.00', $usd['draft']['discount']);
        self::assertSame('60.00', $usd['draft']['individual']);
        self::assertSame('21', $usd['draft']['tax']);

        $gbp = ScenarioSimulator::changeCurrency($usd, 'GBP', $rates, '2024-01-31', '2024-01-31');
        $back = ScenarioSimulator::changeCurrency($gbp, 'EUR', $rates, '2024-01-31', '2024-01-31');
        self::assertSame($original, $back['draft']);
    }

    public function testDetectsConflictAndRejectsInvalidOrMissingFx(): void
    {
        $live = [$this->sub()];
        $changed = array_merge($this->sub(), ['price' => '5', 'individual' => '']);
        $conflict = ScenarioSimulator::simulate(
            [array_merge($this->sub(), ['notes' => 'edited elsewhere'])],
            [['original' => $this->sub(), 'draft' => $changed]],
            '2024-01-31',
            'EUR',
            ['EUR' => '1'],
            '2024-01-31',
        );
        self::assertSame('conflict', $conflict['error']);
        self::assertSame([], $conflict['items']);

        $badFx = ScenarioSimulator::changeCurrency(['original' => $this->sub(), 'draft' => $this->sub()], 'USD', ['EUR' => '1', 'USD' => '1.2'], '2024-02-01', '2024-01-31');
        self::assertSame('fx', $badFx['error'] ?? null);

        $ok = ScenarioSimulator::simulate(
            $live,
            [['original' => $this->sub(), 'draft' => $changed]],
            '2024-01-31',
            'EUR',
            ['EUR' => '1'],
            '2024-01-31',
        );
        self::assertNull($ok['error']);
        self::assertCount(1, $ok['items']);
        self::assertSame('120.01', $this->sub()['price']);
    }
}
