<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Enum\Currency;
use App\Domain\Enum\PaymentKind;
use App\Domain\Exception\DomainConflictException;
use Brick\Math\BigDecimal;

final class PaymentLedger
{
    /**
     * @param array<string, mixed> $payment
     */
    public static function paymentKey(array $payment): string
    {
        return strtolower((string) ($payment['sub'] ?? '')).'/'.(string) ($payment['due'] ?? '');
    }

    /**
     * Calcula saldos restantes de cobros confirmados tras conciliar devoluciones.
     *
     * @param list<array<string, mixed>> $payments
     * @return array<string, array{charge: array<string, mixed>, remaining: BigDecimal}>
     */
    public static function balances(array $payments): array
    {
        $charges = [];
        foreach ($payments as $charge) {
            if (($charge['kind'] ?? '') !== PaymentKind::PAID->value) {
                continue;
            }
            $key = self::paymentKey($charge);
            if (isset($charges[$key])) {
                throw new DomainConflictException('Existe más de un cobro confirmado para el mismo vencimiento.');
            }
            $charges[$key] = [
                'charge' => $charge,
                'remaining' => BigDecimal::of((string) ($charge['amount'] ?? '0')),
            ];
        }

        foreach ($payments as $entry) {
            if (($entry['kind'] ?? '') !== PaymentKind::REFUND->value) {
                continue;
            }
            $key = self::paymentKey($entry);
            if (!isset($charges[$key]) || !self::validRefund($charges[$key]['charge'], $charges[$key]['remaining'], $entry)) {
                throw new DomainConflictException('La devolución no concilia con el cobro original.');
            }
            $charges[$key]['remaining'] = $charges[$key]['remaining']->minus((string) ($entry['amount'] ?? '0'));
        }

        return $charges;
    }

    /**
     * @param array<string, mixed> $charge
     * @param array<string, mixed> $refund
     */
    public static function validRefund(array $charge, BigDecimal $remaining, array $refund): bool
    {
        $amount = BigDecimal::of((string) ($refund['amount'] ?? '0'));

        return ($refund['currency'] ?? '') === ($charge['currency'] ?? '')
            && (string) ($refund['date'] ?? '') >= (string) ($charge['date'] ?? '')
            && $amount->isGreaterThan(0)
            && $remaining->isGreaterThanOrEqualTo($amount);
    }

    /**
     * @param list<array<string, mixed>> $payments
     * @return list<array{charge: array<string, mixed>, remaining: string}>|null
     */
    public static function refundable(array $payments, string $subId): ?array
    {
        $needle = strtolower($subId);
        $related = array_values(array_filter(
            $payments,
            static fn (array $x): bool => strtolower((string) ($x['sub'] ?? '')) === $needle,
        ));

        try {
            $balances = array_values(array_filter(
                self::balances($related),
                static fn (array $b): bool => $b['remaining']->isGreaterThan(0),
            ));
        } catch (DomainConflictException) {
            return null;
        }

        usort(
            $balances,
            static fn (array $a, array $b): int => strcmp(
                (string) ($b['charge']['due'] ?? ''),
                (string) ($a['charge']['due'] ?? ''),
            ),
        );

        return array_map(
            static fn (array $b): array => [
                'charge' => $b['charge'],
                'remaining' => MoneyMath::normalizeTwoDecimals($b['remaining']),
            ],
            $balances,
        );
    }

    /**
     * Valida y normaliza un nuevo movimiento de pago o devolución.
     *
     * @param array<string, mixed> $book
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function recordPayment(array $book, array $item, ?\DateTimeImmutable $now = null): array
    {
        $id = strtolower((string) ($item['id'] ?? ''));
        $subId = strtolower((string) ($item['sub'] ?? ''));
        $kind = (string) ($item['kind'] ?? '');
        $due = (string) ($item['due'] ?? '');
        $date = (string) ($item['date'] ?? '');
        $amount = (string) ($item['amount'] ?? '');
        $currency = (string) ($item['currency'] ?? '');
        $rateDate = (string) ($item['rateDate'] ?? '');
        /** @var array<string, string|null> $rates */
        $rates = \is_array($item['rates'] ?? null) ? $item['rates'] : ['EUR' => '1'];

        if (
            !PaymentKind::tryFrom($kind)
            || !Currency::tryFrom($currency)
            || !CivilDate::isValid($due)
            || !CivilDate::isValid($date)
            || !MoneyMath::isValidMoney($amount)
            || ($rates['EUR'] ?? null) !== '1'
        ) {
            throw new DomainConflictException('Datos de pago inválidos.');
        }

        /** @var list<array<string, mixed>> $subscriptions */
        $subscriptions = $book['subscriptions'] ?? [];
        /** @var list<array<string, mixed>> $payments */
        $payments = $book['payments'] ?? [];
        /** @var array<string, mixed> $settings */
        $settings = $book['settings'] ?? [];
        $zone = (string) ($settings['zone'] ?? 'Europe/Madrid');
        $base = (string) ($settings['currency'] ?? 'EUR');

        $sub = null;
        foreach ($subscriptions as $candidate) {
            if (strtolower((string) ($candidate['id'] ?? '')) === $subId) {
                $sub = $candidate;
                break;
            }
        }
        if ($sub === null) {
            throw new DomainConflictException('Suscripción no encontrada para registrar el pago.');
        }

        foreach ($payments as $existing) {
            if (strtolower((string) ($existing['id'] ?? '')) === $id) {
                throw new DomainConflictException('El identificador del movimiento ya existe.');
            }
        }

        if ($date > CivilDate::today($zone, $now)) {
            throw new DomainConflictException('La fecha de operación no puede ser futura.');
        }

        if ($currency !== $base) {
            $curRate = $rates[$currency] ?? null;
            $baseRate = $rates[$base] ?? null;
            if (
                $curRate === null || !MoneyMath::isValidRate($curRate)
                || $baseRate === null || !MoneyMath::isValidRate($baseRate)
                || $rateDate === '' || !CivilDate::isValid($rateDate)
                || $rateDate > $date
            ) {
                throw new DomainConflictException('Falta una tasa de cambio histórica válida para el pago.');
            }
        }

        $source = $sub;
        if ($kind === PaymentKind::REFUND->value || $kind === PaymentKind::PAID->value) {
            $key = $subId.'/'.$due;
            $related = array_values(array_filter(
                $payments,
                static fn (array $x): bool => self::paymentKey($x) === $key,
            ));
            $balances = self::balances($related);
            $match = $balances[$key] ?? null;
            if ($kind === PaymentKind::PAID->value && $match !== null) {
                throw new DomainConflictException('Este vencimiento ya tiene un cobro confirmado.');
            }
            if ($kind === PaymentKind::REFUND->value) {
                if ($match === null || !self::validRefund($match['charge'], $match['remaining'], [
                    'currency' => $currency,
                    'date' => $date,
                    'amount' => $amount,
                ])) {
                    throw new DomainConflictException('La devolución supera el saldo disponible o no coincide con el cobro.');
                }
                $source = $match['charge'];
            }
        }

        if ((string) ($source['currency'] ?? '') !== $currency) {
            throw new DomainConflictException('La divisa no coincide con el servicio o el cobro original.');
        }

        $normalizedRates = ['EUR' => '1'];
        foreach (['USD', 'GBP'] as $code) {
            if (isset($rates[$code]) && $rates[$code] !== '') {
                if (!MoneyMath::isValidRate((string) $rates[$code])) {
                    throw new DomainConflictException('Tasa manual inválida.');
                }
                $normalizedRates[$code] = (string) $rates[$code];
            }
        }

        return [
            'id' => $id,
            'sub' => $subId,
            'kind' => $kind,
            'due' => $due,
            'date' => $date,
            'amount' => $amount,
            'currency' => $currency,
            'rates' => $normalizedRates,
            'rateDate' => $rateDate,
            'provider' => (string) ($source['provider'] ?? ''),
            'category' => (string) ($source['category'] ?? ''),
            'method' => (string) ($source['method'] ?? ''),
        ];
    }
}
