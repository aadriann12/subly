<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Exception\MissingExchangeRateException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class InsightsEngine
{
    /**
     * @param array<string, mixed> $book
     * @param array<string, string|null> $rates
     * @return list<array{s: array<string, mixed>, key: string, code: string, amount: BigDecimal, data: string}>
     */
    public static function insights(array $book, string $date, array $rates): array
    {
        /** @var array<string, mixed> $settings */
        $settings = $book['settings'] ?? BackupValidator::defaultSettings();
        /** @var list<array<string, mixed>> $subscriptions */
        $subscriptions = $book['subscriptions'] ?? [];
        /** @var list<array<string, mixed>> $decisions */
        $decisions = $book['savings_recommendations'] ?? [];
        /** @var list<array<string, mixed>> $events */
        $events = $book['subscription_events'] ?? [];

        $base = (string) ($settings['currency'] ?? 'EUR');
        $budget = (string) ($settings['budget'] ?? '0');

        $items = array_values(array_filter(
            $subscriptions,
            static fn (array $s): bool => MoneyMath::isActive($s, $date),
        ));
        $recurring = self::recurringServices($subscriptions, $date);

        $result = [];
        foreach ($items as $s) {
            $cost = MoneyMath::equivalent($s, $date, $base, $rates, true, true)
                ->dividedBy(12, 20, RoundingMode::HalfUp);
            $sId = (string) ($s['id'] ?? '');
            $sNameKey = self::nameKey($s);

            $add = static function (string $code, string $data, ?BigDecimal $amount = null) use (&$result, $s, $sId, $decisions, $date, $cost): void {
                $key = $code.$sId;
                foreach ($decisions as $d) {
                    if ((string) ($d['key'] ?? '') === $key && (string) ($d['until'] ?? '') >= $date) {
                        return;
                    }
                }
                $val = $amount ?? $cost;
                if ($val->isLessThan(0)) {
                    $val = BigDecimal::zero();
                }
                $result[] = [
                    's' => $s,
                    'key' => $key,
                    'code' => $code,
                    'amount' => $val,
                    'data' => $data,
                ];
            };

            $same = null;
            if (self::isRecurring($s, $date)) {
                foreach ($recurring as $v) {
                    if ((string) ($v['id'] ?? '') !== $sId && self::nameKey($v) === $sNameKey) {
                        $same = $v;
                        break;
                    }
                }
            }
            if ($same !== null) {
                $add('duplicate', (string) ($same['name'] ?? ''));
            }

            $similar = null;
            $cat = (string) ($s['category'] ?? 'Otros');
            foreach ($items as $v) {
                if ((string) ($v['id'] ?? '') !== $sId && (string) ($v['category'] ?? '') === $cat && $cat !== 'Otros') {
                    $similar = $v;
                    break;
                }
            }
            if ($similar !== null && $same === null) {
                $add('similar', (string) ($similar['name'] ?? '').' · '.$cat, BigDecimal::zero());
            }

            $usage = (string) ($s['usage'] ?? 'unknown');
            if ($usage === 'low') {
                $add('lowUse', $usage);
            }

            if (BigDecimal::of($budget)->isGreaterThan(0)) {
                $fifth = BigDecimal::of($budget)->dividedBy(5, 20, RoundingMode::HalfUp);
                if ($cost->isGreaterThanOrEqualTo($fifth)) {
                    $add('large', $budget.' '.$base);
                }
            }

            $trial = (string) ($s['trial'] ?? '');
            if (($s['state'] ?? '') === 'trial' && $trial !== '' && $trial <= CivilDate::plusDays($date, 7)) {
                $add('trialEnd', $trial);
            }

            $increase = null;
            foreach ($events as $v) {
                if (
                    (string) ($v['sub'] ?? '') === $sId
                    && (string) ($v['action'] ?? '') === 'price'
                    && MoneyMath::isValidMoney((string) ($v['before'] ?? ''))
                    && MoneyMath::isValidMoney((string) ($v['after'] ?? ''))
                    && BigDecimal::of((string) $v['before'])->isLessThan(BigDecimal::of((string) $v['after']))
                    && (string) ($v['after'] ?? '') === (string) ($s['price'] ?? '')
                ) {
                    $increase = $v;
                }
            }
            if ($increase !== null) {
                $hasLaterStructuralChange = false;
                $incDate = (string) ($increase['date'] ?? '');
                foreach ($events as $v) {
                    if (
                        (string) ($v['sub'] ?? '') === $sId
                        && \in_array((string) ($v['action'] ?? ''), ['currency', 'period', 'interval'], true)
                        && (string) ($v['date'] ?? '') >= $incDate
                    ) {
                        $hasLaterStructuralChange = true;
                        break;
                    }
                }
                if (!$hasLaterStructuralChange) {
                    $oldSub = $s;
                    $oldSub['price'] = (string) ($increase['before'] ?? '0');
                    $oldCost = MoneyMath::equivalent($oldSub, $date, $base, $rates, false, true);
                    $add('increase', (string) $increase['before'].' → '.(string) $increase['after'], $cost->minus($oldCost));
                }
            }

            if ($usage === 'unknown' && (string) ($s['start'] ?? '') < CivilDate::addMonths($date, -6)) {
                $add('review', (string) ($s['start'] ?? ''), BigDecimal::zero());
            }

            $annual = (string) ($s['annual'] ?? '');
            if ($annual !== '') {
                $annualMonthly = MoneyMath::convert($annual, (string) ($s['currency'] ?? 'EUR'), $base, $rates)
                    ->dividedBy(12, 20, RoundingMode::HalfUp);
                $saving = $cost->minus($annualMonthly);
                if ($saving->isGreaterThan(0)) {
                    $add('annualOffer', $annual.' '.(string) ($s['currency'] ?? 'EUR'), $saving);
                }
            }

            if ((bool) ($s['shareable'] ?? false) && (string) ($s['people'] ?? '') === '') {
                $add('shareOffer', '50 / 50', $cost->dividedBy(2, 20, RoundingMode::HalfUp));
            }
        }

        return $result;
    }

    /**
     * Toma la mejor alternativa por servicio y reserva al menos un servicio por nombre normalizado.
     *
     * @param array<string, mixed> $book
     * @param list<array{s: array<string, mixed>, key: string, code: string, amount: BigDecimal, data: string}> $tips
     */
    public static function potentialSavings(array $book, string $date, array $tips): BigDecimal
    {
        /** @var array<string, BigDecimal> $best */
        $best = [];
        foreach ($tips as $tip) {
            $id = (string) ($tip['s']['id'] ?? '');
            $prev = $best[$id] ?? BigDecimal::zero();
            if ($tip['amount']->isGreaterThan($prev)) {
                $best[$id] = $tip['amount'];
            }
        }

        /** @var list<array<string, mixed>> $subscriptions */
        $subscriptions = $book['subscriptions'] ?? [];
        /** @var array<string, list<BigDecimal>> $groups */
        $groups = [];
        foreach (self::recurringServices($subscriptions, $date) as $s) {
            $key = self::nameKey($s);
            $id = (string) ($s['id'] ?? '');
            $groups[$key][] = $best[$id] ?? BigDecimal::zero();
        }

        $groupTotals = [];
        foreach ($groups as $values) {
            if (\count($values) > 1) {
                $min = $values[0];
                foreach ($values as $v) {
                    if ($v->isLessThan($min)) {
                        $min = $v;
                    }
                }
                $groupTotals[] = MoneyMath::sum($values)->minus($min);
            } else {
                $groupTotals[] = $values[0];
            }
        }

        return MoneyMath::sum($groupTotals);
    }

    /**
     * Genera avisos para un día civil. La falta de tasas FX no suprime recordatorios individuales.
     *
     * @param array<string, mixed> $book
     * @param array<string, string|null> $rates
     * @return list<array{key: string, body: string}>
     */
    public static function notices(array $book, string $date, array $rates): array
    {
        /** @var array<string, mixed> $settings */
        $settings = $book['settings'] ?? BackupValidator::defaultSettings();
        /** @var list<array<string, mixed>> $subscriptions */
        $subscriptions = $book['subscriptions'] ?? [];
        /** @var list<array<string, mixed>> $payments */
        $payments = $book['payments'] ?? [];
        /** @var list<array<string, mixed>> $events */
        $events = $book['subscription_events'] ?? [];

        $en = ($settings['lang'] ?? 'es') === 'en';
        $base = (string) ($settings['currency'] ?? 'EUR');
        $out = [];

        $add = static function (string $key, string $body) use (&$out, $date): void {
            $out[] = ['key' => $key.'-'.$date, 'body' => $body];
        };

        foreach ($subscriptions as $s) {
            if (!MoneyMath::isActive($s, $date)) {
                continue;
            }
            $sId = (string) ($s['id'] ?? '');
            $sName = (string) ($s['name'] ?? '');
            $daysSpec = (string) ($s['days'] ?? '');
            if ($daysSpec === '') {
                $daysSpec = (string) ($settings['days'] ?? '0,1,3');
            }
            $uniqueOffsets = array_unique(array_map(
                static fn (string $x): int => (int) trim($x),
                explode(',', $daysSpec),
            ));

            foreach ($uniqueOffsets as $offset) {
                $day = CivilDate::plusDays($date, $offset);
                foreach (RecurrenceScheduler::events([$s], $payments, $day, $day) as $e) {
                    $label = match ($e['type']) {
                        'forecast' => ($s['period'] ?? '') === 'year'
                            ? ($en ? 'Annual renewal' : 'Renovación anual')
                            : ($en ? 'Expected charge' : 'Cobro previsto'),
                        'deadline' => $en ? 'Cancellation deadline' : 'Límite de cancelación',
                        'trial' => $en ? 'Trial ends' : 'Fin de prueba',
                        default => $en ? 'Expiry' : 'Vencimiento',
                    };
                    $add($sId.$e['type'].$day, $label.' · '.$sName.' · '.$day);
                }
            }

            if (($s['state'] ?? '') === 'pending') {
                $add('pending'.$sId, ($en ? 'Pending' : 'Pendiente').' · '.$sName);
            }
        }

        foreach ($events as $v) {
            if ((string) ($v['date'] ?? '') === $date && (string) ($v['action'] ?? '') === 'price') {
                $subName = '';
                foreach ($subscriptions as $s) {
                    if ((string) ($s['id'] ?? '') === (string) ($v['sub'] ?? '')) {
                        $subName = (string) ($s['name'] ?? '');
                        break;
                    }
                }
                $add((string) ($v['id'] ?? ''), ($en ? 'Price change' : 'Cambio de precio').' · '.$subName);
            }
        }

        foreach ($subscriptions as $s) {
            $cur = (string) ($s['currency'] ?? 'EUR');
            if (MoneyMath::isActive($s, $date) && $cur !== $base) {
                if (empty($rates[$cur]) || empty($rates[$base])) {
                    return $out;
                }
            }
        }

        try {
            $total = MoneyMath::sum(array_map(
                static fn (array $s): BigDecimal => MoneyMath::equivalent($s, $date, $base, $rates),
                $subscriptions,
            ));
        } catch (MissingExchangeRateException) {
            return $out;
        }

        $budget = BigDecimal::of((string) ($settings['budget'] ?? '0'));
        if ($budget->isGreaterThan(0)) {
            $thresholds = array_unique(array_map(
                static fn (string $x): int => (int) trim($x),
                explode(',', (string) ($settings['thresholds'] ?? '50,75,90,100')),
            ));
            foreach ($thresholds as $n) {
                $limit = $budget->multipliedBy($n)->dividedBy(100, 20, RoundingMode::HalfUp);
                if ($total->isGreaterThanOrEqualTo($limit)) {
                    $out[] = [
                        'key' => 'budget'.$n.substr($date, 0, 7),
                        'body' => ($en ? 'Budget' : 'Presupuesto').' ≥ '.$n.'%',
                    ];
                }
            }
        }

        $weekly = (bool) ($settings['weekly'] ?? false);
        $monthly = (bool) ($settings['monthly'] ?? false);
        $first = (int) ($settings['first'] ?? '1');
        if (($weekly && CivilDate::dayOfWeekUtc($date) === $first) || ($monthly && str_ends_with($date, '-01'))) {
            $add(
                'summary',
                ($en ? 'Monthly equivalent' : 'Equivalente mensual').' · '.MoneyMath::normalizeTwoDecimals($total).' '.$base,
            );
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $s
     */
    private static function nameKey(array $s): string
    {
        return mb_strtolower(trim((string) ($s['name'] ?? '')));
    }

    /**
     * @param array<string, mixed> $s
     */
    private static function isRecurring(array $s, string $date): bool
    {
        return MoneyMath::isActive($s, $date)
            && (string) ($s['start'] ?? '') <= $date
            && (bool) ($s['auto'] ?? true)
            && !\in_array((string) ($s['period'] ?? ''), ['once', 'prepaid'], true);
    }

    /**
     * @param list<array<string, mixed>> $subscriptions
     * @return list<array<string, mixed>>
     */
    private static function recurringServices(array $subscriptions, string $date): array
    {
        return array_values(array_filter(
            $subscriptions,
            static fn (array $s): bool => self::isRecurring($s, $date),
        ));
    }
}
