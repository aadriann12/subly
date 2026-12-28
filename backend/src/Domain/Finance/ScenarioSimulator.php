<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Exception\DomainValidationException;
use Brick\Math\BigDecimal;

final class ScenarioSimulator
{
    /**
     * @param array<string, string|null> $rates
     */
    public static function canConvert(string $from, string $to, array $rates, string $rateDate, string $day): bool
    {
        if ($from === $to) {
            return true;
        }
        if (!CivilDate::isValid($rateDate) || $rateDate > $day) {
            return false;
        }
        if (($rates['EUR'] ?? null) !== '1') {
            return false;
        }
        $fromRate = $rates[$from] ?? null;
        $toRate = $rates[$to] ?? null;

        return $fromRate !== null && $toRate !== null
            && MoneyMath::isValidRate($fromRate)
            && MoneyMath::isValidRate($toRate);
    }

    /**
     * Convierte los importes desde source para evitar redondeo acumulado y conserva tax.
     *
     * @param array{original?: array<string, mixed>|null, draft: array<string, mixed>, source?: array<string, mixed>|null, error?: string|null} $row
     * @param array<string, string|null> $rates
     * @return array{original?: array<string, mixed>|null, draft: array<string, mixed>, source?: array<string, mixed>|null, error?: string|null}
     */
    public static function changeCurrency(array $row, string $target, array $rates, string $rateDate, string $day): array
    {
        $source = $row['source'] ?? $row['draft'];
        $sourceCurrency = (string) ($source['currency'] ?? 'EUR');
        if (!self::canConvert($sourceCurrency, $target, $rates, $rateDate, $day)) {
            $row['error'] = 'fx';

            return $row;
        }

        $draft = $row['draft'];
        $draft['currency'] = $target;

        foreach (['price', 'discount', 'individual', 'annual'] as $key) {
            $value = (string) ($source[$key] ?? '');
            if ($value === '' && $key !== 'price') {
                continue;
            }
            if (!MoneyMath::isValidMoney($value)) {
                $row['error'] = 'invalid';

                return $row;
            }
            $converted = $sourceCurrency === $target
                ? $value
                : MoneyMath::normalizeTwoDecimals(MoneyMath::convert($value, $sourceCurrency, $target, $rates));
            if (
                !MoneyMath::isValidMoney($converted)
                || (BigDecimal::of($value)->isGreaterThan(0) && BigDecimal::of($converted)->isZero())
            ) {
                $row['error'] = 'invalid';

                return $row;
            }
            $draft[$key] = $converted;
        }

        return [
            'original' => $row['original'] ?? null,
            'draft' => $draft,
            'source' => $source,
            'error' => null,
        ];
    }

    /**
     * Evalúa un escenario sin mutar los datos en vivo.
     *
     * @param list<array<string, mixed>> $live
     * @param list<array{original?: array<string, mixed>|null, draft: array<string, mixed>, source?: array<string, mixed>|null, error?: string|null}> $edits
     * @param array<string, string|null> $rates
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     items: list<array<string, mixed>>,
     *     error: ?string,
     *     before: ?string,
     *     after: ?string,
     *     diff: ?string,
     *     annualDiff: ?string,
     *     threeYearDiff: ?string,
     *     fiveYearDiff: ?string
     * }
     */
    public static function simulate(
        array $live,
        array $edits,
        string $day,
        string $base,
        array $rates,
        string $rateDate,
    ): array {
        $current = [];
        foreach ($live as $s) {
            $current[strtolower((string) ($s['id'] ?? ''))] = $s;
        }

        $pending = [];
        foreach ($edits as $edit) {
            $hasError = !empty($edit['error']);
            $original = $edit['original'] ?? null;
            $draft = $edit['draft'];
            if ($hasError || $original === null || !self::same($original, $draft)) {
                $pending[strtolower((string) ($draft['id'] ?? ''))] = $edit;
            }
        }

        $rows = [];
        foreach ($live as $s) {
            $id = strtolower((string) ($s['id'] ?? ''));
            if (MoneyMath::isActive($s, $day) || isset($pending[$id])) {
                $rows[] = $pending[$id] ?? ['original' => $s, 'draft' => $s, 'error' => null];
            }
        }
        foreach ($pending as $id => $row) {
            if (!isset($current[$id])) {
                $rows[] = $row;
            }
        }

        $items = [];
        $error = null;
        foreach ($pending as $id => $row) {
            $existing = $current[$id] ?? null;
            $original = $row['original'] ?? null;
            if ($original !== null) {
                if ($existing === null || !self::same($original, $existing)) {
                    $error = 'conflict';
                    break;
                }
            } elseif ($existing !== null) {
                $error = 'conflict';
                break;
            }

            if (!empty($row['error'])) {
                $error = (string) $row['error'];
                break;
            }

            try {
                $items[] = BackupValidator::validateSubscription($row['draft']);
            } catch (DomainValidationException) {
                $error = 'invalid';
                break;
            }
        }

        if ($error === null && \count($items) > 500) {
            $error = 'invalid';
        }

        $drafts = array_map(static fn (array $r): array => $r['draft'], $rows);
        if ($error === null) {
            $toCheck = array_merge(
                array_values(array_filter($live, static fn (array $s): bool => MoneyMath::isActive($s, $day))),
                $drafts,
            );
            foreach ($toCheck as $s) {
                if (!self::canConvert((string) ($s['currency'] ?? 'EUR'), $base, $rates, $rateDate, $day)) {
                    $error = 'fx';
                    break;
                }
            }
        }

        if ($error !== null) {
            return [
                'rows' => $rows,
                'items' => [],
                'error' => $error,
                'before' => null,
                'after' => null,
                'diff' => null,
                'annualDiff' => null,
                'threeYearDiff' => null,
                'fiveYearDiff' => null,
            ];
        }

        $before = MoneyMath::sum(array_map(
            static fn (array $s): BigDecimal => MoneyMath::equivalent($s, $day, $base, $rates),
            $live,
        ));
        $after = MoneyMath::sum(array_map(
            static fn (array $s): BigDecimal => MoneyMath::equivalent($s, $day, $base, $rates),
            $drafts,
        ));
        $diff = $before->minus($after);
        $annualDiff = $diff->multipliedBy(12);

        return [
            'rows' => $rows,
            'items' => $items,
            'error' => null,
            'before' => MoneyMath::normalizeTwoDecimals($before),
            'after' => MoneyMath::normalizeTwoDecimals($after),
            'diff' => MoneyMath::normalizeTwoDecimals($diff),
            'annualDiff' => MoneyMath::normalizeTwoDecimals($annualDiff),
            'threeYearDiff' => MoneyMath::normalizeTwoDecimals($annualDiff->multipliedBy(3)),
            'fiveYearDiff' => MoneyMath::normalizeTwoDecimals($annualDiff->multipliedBy(5)),
        ];
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    private static function same(array $left, array $right): bool
    {
        if (\count($left) !== \count($right)) {
            return false;
        }
        foreach ($left as $k => $v) {
            if (!\array_key_exists($k, $right) || $right[$k] !== $v) {
                return false;
            }
        }

        return true;
    }
}
