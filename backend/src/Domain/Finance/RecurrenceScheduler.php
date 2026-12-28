<?php

declare(strict_types=1);

namespace App\Domain\Finance;

final class RecurrenceScheduler
{
    private const MAX_ITERATIONS = 100000;

    /**
     * Calcula fechas de cobro previstas entre $from y $to (inclusive), excluyendo
     * vencimientos ya confirmados como 'paid'.
     *
     * @param array<string, mixed> $sub
     * @param list<array<string, mixed>> $payments
     * @return list<string>
     */
    public static function schedule(array $sub, string $from, string $to, array $payments = []): array
    {
        $result = [];
        $period = (string) ($sub['period'] ?? '');
        if (!MoneyMath::isActive($sub, $from) || $period === 'prepaid' || $from > $to) {
            return $result;
        }

        $step = MoneyMath::step($sub);
        $months = $step['months'];
        $days = $step['days'];

        $next = (string) ($sub['next'] ?? '');
        $trial = (string) ($sub['trial'] ?? '');
        $start = $trial > $next ? $trial : $next;
        if (!CivilDate::isValid($start)) {
            return $result;
        }

        $subId = strtolower((string) ($sub['id'] ?? ''));
        $paid = [];
        foreach ($payments as $p) {
            if (
                strtolower((string) ($p['sub'] ?? '')) === $subId
                && (string) ($p['kind'] ?? '') === 'paid'
            ) {
                $paid[(string) ($p['due'] ?? '')] = true;
            }
        }

        $auto = (bool) ($sub['auto'] ?? true);
        $end = (string) ($sub['end'] ?? '');
        $state = (string) ($sub['state'] ?? '');
        $toYear = (int) substr($to, 0, 4);
        $startYear = (int) substr($start, 0, 4);
        $startMonth = (int) substr($start, 5, 2);

        $i = 0;
        if ($days !== null && $days > 0) {
            $diff = CivilDate::daysBetween($start, $from);
            $i = max(0, intdiv($diff, $days));
        } elseif ($months !== null && $months > 0) {
            $fromYear = (int) substr($from, 0, 4);
            $fromMonth = (int) substr($from, 5, 2);
            $monthsDiff = ($fromYear - $startYear) * 12 + ($fromMonth - $startMonth);
            $i = max(0, intdiv($monthsDiff, $months));
        }

        if (!$auto) {
            $i = 0;
        }

        for (; $i < self::MAX_ITERATIONS; ++$i) {
            if ($months !== null && $months > 0) {
                $projectedYear = $startYear + intdiv(($startMonth - 1) + ($i * $months), 12);
                if ($projectedYear > $toYear) {
                    break;
                }
                $d = CivilDate::addMonths($start, $i * $months);
            } elseif ($days !== null && $days > 0) {
                // Evita desbordamiento por encima de 9999-12-31
                $maxDaysRemaining = CivilDate::daysBetween($start, CivilDate::MAX_DATE);
                if ($i * $days > $maxDaysRemaining) {
                    break;
                }
                $d = CivilDate::plusDays($start, $i * $days);
            } else {
                $d = $start;
            }

            if ($d > $to || ($end !== '' && $d > $end) || ($state === 'ending' && $end !== '' && $d === $end)) {
                break;
            }

            if ($d >= $from && !isset($paid[$d])) {
                $result[] = $d;
            }

            if (!$auto || ($months === null && $days === null)) {
                break;
            }
        }

        return $result;
    }

    /**
     * Genera previsiones y hitos (límite de cancelación, fin de prueba, vencimiento).
     *
     * @param list<array<string, mixed>> $subscriptions
     * @param list<array<string, mixed>> $payments
     * @return list<array{sub: array<string, mixed>, date: string, type: string, value: string}>
     */
    public static function events(array $subscriptions, array $payments, string $from, string $to): array
    {
        $out = [];
        foreach ($subscriptions as $sub) {
            foreach (self::schedule($sub, $from, $to, $payments) as $date) {
                $out[] = [
                    'sub' => $sub,
                    'date' => $date,
                    'type' => 'forecast',
                    'value' => MoneyMath::normalizeTwoDecimals(MoneyMath::gross($sub, $date)),
                ];
            }
            if (MoneyMath::isActive($sub, $from)) {
                $milestones = [
                    ['deadline', (string) ($sub['deadline'] ?? '')],
                    ['trial', (string) ($sub['trial'] ?? '')],
                    ['expired', (string) ($sub['end'] ?? '')],
                ];
                foreach ($milestones as [$type, $date]) {
                    if ($date !== '' && $date >= $from && $date <= $to) {
                        $out[] = [
                            'sub' => $sub,
                            'date' => $date,
                            'type' => $type,
                            'value' => '0.00',
                        ];
                    }
                }
            }
        }

        usort($out, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return $out;
    }
}
