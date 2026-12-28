<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Exception\DomainValidationException;
use App\Domain\Exception\MissingExchangeRateException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class MoneyMath
{
    public const MONEY_REGEX = '/^\d{1,9}(\.\d{1,2})?$/';
    public const RATE_REGEX = '/^\d{1,5}(\.\d{1,8})?$/';
    private const DIVISION_SCALE = 20;

    public static function isValidMoney(string $value): bool
    {
        return preg_match(self::MONEY_REGEX, $value) === 1;
    }

    public static function isValidRate(string $value): bool
    {
        if (preg_match(self::RATE_REGEX, $value) !== 1) {
            return false;
        }

        return BigDecimal::of($value)->isGreaterThan(0);
    }

    public static function decimal(string|BigDecimal $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }
        if (!self::isValidMoney($value)) {
            throw new DomainValidationException(sprintf('Importe decimal inválido: %s', $value));
        }

        return BigDecimal::of($value);
    }

    /**
     * @param array<string, mixed> $sub
     * @return array{months: ?int, days: ?int}
     */
    public static function step(array $sub): array
    {
        $period = (string) ($sub['period'] ?? '');
        $interval = (int) ($sub['interval'] ?? 1);

        $months = match ($period) {
            'monthly' => 1,
            'bimonthly' => 2,
            'quarter' => 3,
            'half' => 6,
            'year' => 12,
            'years' => $interval * 12,
            default => null,
        };

        $days = match ($period) {
            'daily' => 1,
            'weekly' => 7,
            'fortnight' => 14,
            'custom' => $interval,
            default => null,
        };

        return ['months' => $months, 'days' => $days];
    }

    /**
     * @param array<string, mixed> $sub
     */
    public static function isActive(array $sub, string $date): bool
    {
        if ((bool) ($sub['archived'] ?? false)) {
            return false;
        }
        $state = (string) ($sub['state'] ?? '');
        if (!\in_array($state, ['active', 'trial', 'pending', 'ending'], true)) {
            return false;
        }
        $end = (string) ($sub['end'] ?? '');

        return $end === '' || $end >= $date;
    }

    /**
     * Calcula el importe bruto con descuento vigente e impuesto, redondeado a 2 decimales.
     *
     * @param array<string, mixed> $sub
     */
    public static function gross(array $sub, string $date, bool $personal = false): BigDecimal
    {
        $individual = (string) ($sub['individual'] ?? '');
        $price = (string) ($sub['price'] ?? '0');
        $base = BigDecimal::of($personal && $individual !== '' ? $individual : $price);

        $until = (string) ($sub['until'] ?? '');
        $discount = (string) ($sub['discount'] ?? '0');
        if ($until !== '' && $until >= $date && $discount !== '') {
            $disc = BigDecimal::of($discount);
            $effectiveDiscount = $disc->isLessThan($base) ? $disc : $base;
            $base = $base->minus($effectiveDiscount);
        }

        $tax = (string) ($sub['tax'] ?? '0');
        $taxMultiplier = BigDecimal::of($tax === '' ? '0' : $tax)
            ->dividedBy(BigDecimal::of(100), self::DIVISION_SCALE, RoundingMode::HalfUp)
            ->plus(BigDecimal::of(1));

        return $base->multipliedBy($taxMultiplier)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * @param array<string, string|null> $rates Unidades de cada moneda por 1 EUR.
     */
    public static function convert(
        BigDecimal|string $amount,
        string $from,
        string $to,
        array $rates,
    ): BigDecimal {
        $value = $amount instanceof BigDecimal ? $amount : BigDecimal::of($amount);
        if ($from === $to) {
            return $value;
        }
        $fromRate = $rates[$from] ?? null;
        $toRate = $rates[$to] ?? null;
        if ($fromRate === null || $fromRate === '' || $toRate === null || $toRate === '') {
            throw new MissingExchangeRateException(sprintf('Falta tasa de cambio para convertir %s a %s.', $from, $to));
        }
        if (!self::isValidRate($fromRate) || !self::isValidRate($toRate)) {
            throw new MissingExchangeRateException('Tasa de cambio inválida.');
        }

        return $value
            ->multipliedBy(BigDecimal::of($toRate))
            ->dividedBy(BigDecimal::of($fromRate), self::DIVISION_SCALE, RoundingMode::HalfUp);
    }

    /**
     * Equivalente mensual o anual (p. ej. 120 EUR anual = 10 EUR/mes; diarios sobre 365 días).
     *
     * @param array<string, mixed> $sub
     * @param array<string, string|null> $rates
     */
    public static function equivalent(
        array $sub,
        string $date,
        string $baseCurrency,
        array $rates,
        bool $annual = false,
        bool $personal = false,
    ): BigDecimal {
        $step = self::step($sub);
        $start = (string) ($sub['start'] ?? '');
        $auto = (bool) ($sub['auto'] ?? true);

        if (
            !self::isActive($sub, $date)
            || $start > $date
            || !$auto
            || ($step['days'] === null && $step['months'] === null)
        ) {
            return BigDecimal::zero();
        }

        $gross = self::gross($sub, $date, $personal);
        $currency = (string) ($sub['currency'] ?? 'EUR');
        $converted = self::convert($gross, $currency, $baseCurrency, $rates);

        $year = $step['months'] !== null
            ? $converted->multipliedBy(12)->dividedBy($step['months'], self::DIVISION_SCALE, RoundingMode::HalfUp)
            : $converted->multipliedBy(365)->dividedBy((int) $step['days'], self::DIVISION_SCALE, RoundingMode::HalfUp);

        return $annual
            ? $year
            : $year->dividedBy(12, self::DIVISION_SCALE, RoundingMode::HalfUp);
    }

    /**
     * @param array<string, mixed> $payment
     */
    public static function paidValue(array $payment, string $baseCurrency): BigDecimal
    {
        $kind = (string) ($payment['kind'] ?? '');
        $multiplier = match ($kind) {
            'paid' => 1,
            'refund' => -1,
            default => 0,
        };
        if ($multiplier === 0) {
            return BigDecimal::zero();
        }

        /** @var array<string, string|null> $rates */
        $rates = \is_array($payment['rates'] ?? null) ? $payment['rates'] : [];
        $converted = self::convert(
            (string) ($payment['amount'] ?? '0'),
            (string) ($payment['currency'] ?? 'EUR'),
            $baseCurrency,
            $rates,
        );

        return $converted->multipliedBy($multiplier);
    }

    /**
     * @param list<BigDecimal> $values
     */
    public static function sum(array $values): BigDecimal
    {
        $acc = BigDecimal::zero();
        foreach ($values as $value) {
            $acc = $acc->plus($value);
        }

        return $acc;
    }

    /**
     * Reparte un total en céntimos enteros garantizando suma exacta.
     *
     * @param list<string> $people
     * @return array<string, int>
     */
    public static function splitCents(int $totalCents, array $people): array
    {
        if ($totalCents <= 0) {
            throw new DomainValidationException('El importe a repartir debe ser positivo.');
        }
        $ids = array_values(array_unique($people));
        if ($ids === []) {
            throw new DomainValidationException('Se requiere al menos un miembro para repartir.');
        }
        sort($ids, SORT_STRING);

        $count = \count($ids);
        $base = intdiv($totalCents, $count);
        $remainder = $totalCents % $count;

        $result = [];
        foreach ($ids as $index => $personId) {
            $result[$personId] = $base + ($index < $remainder ? 1 : 0);
        }

        return $result;
    }

    public static function normalizeTwoDecimals(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HalfUp);
    }
}
