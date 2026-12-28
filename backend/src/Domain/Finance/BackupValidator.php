<?php

declare(strict_types=1);

namespace App\Domain\Finance;

use App\Domain\Enum\BillingPeriod;
use App\Domain\Enum\Currency;
use App\Domain\Enum\DecisionAction;
use App\Domain\Enum\PaymentKind;
use App\Domain\Enum\SubscriptionState;
use App\Domain\Enum\UsageLevel;
use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainValidationException;
use App\Domain\Validation\SensitiveTextGuard;
use Brick\Math\BigDecimal;

final class BackupValidator
{
    public const BACKUP_VERSION = 1;
    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const OFFSETS_REGEX = '/^\d{1,3}(,\s*\d{1,3}){0,15}$/';

    /**
     * Valida y sanea una copia JSON v1 (también acepta copias heredadas sin versión).
     * Descarta campos no confiables como uid o admin.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     version: int,
     *     subscriptions: list<array<string, mixed>>,
     *     payments: list<array<string, mixed>>,
     *     subscription_events: list<array<string, mixed>>,
     *     payment_methods: list<array<string, mixed>>,
     *     budgets: list<array<string, mixed>>,
     *     savings_recommendations: list<array<string, mixed>>,
     *     settings: array<string, mixed>
     * }
     */
    public static function validate(array $input, ?\DateTimeImmutable $now = null): array
    {
        if (\array_key_exists('version', $input) && $input['version'] !== self::BACKUP_VERSION) {
            throw new DomainValidationException('Versión de copia de seguridad no compatible.');
        }

        $settings = self::validateSettings(self::requireArray($input, 'settings'));
        $subscriptions = self::validateList($input, 'subscriptions', 5000, [self::class, 'validateSubscription']);
        $payments = self::validateList($input, 'payments', 50000, [self::class, 'validatePayment']);
        $events = self::validateList($input, 'subscription_events', 50000, [self::class, 'validateEvent']);
        $methods = self::validateList($input, 'payment_methods', 1000, [self::class, 'validateMethod']);
        $budgets = self::validateList($input, 'budgets', 5000, [self::class, 'validateBudget']);
        $decisions = self::validateList($input, 'savings_recommendations', 5000, [self::class, 'validateDecision']);

        $day = CivilDate::today((string) $settings['zone'], $now);
        foreach ($payments as $p) {
            if ((string) $p['date'] > $day) {
                throw new DomainValidationException('La copia contiene pagos con fecha futura.');
            }
        }

        foreach ([$subscriptions, $payments, $events, $methods, $budgets, $decisions] as $rows) {
            $seen = [];
            foreach ($rows as $row) {
                $id = strtolower((string) $row['id']);
                if (isset($seen[$id])) {
                    throw new DomainValidationException('La copia contiene identificadores duplicados.');
                }
                $seen[$id] = true;
            }
        }

        $subIds = [];
        foreach ($subscriptions as $sub) {
            $subIds[strtolower((string) $sub['id'])] = true;
        }
        foreach ($payments as $p) {
            if (!isset($subIds[strtolower((string) $p['sub'])])) {
                throw new DomainValidationException('La copia contiene pagos huérfanos sin suscripción.');
            }
        }
        foreach ($events as $e) {
            if (!isset($subIds[strtolower((string) $e['sub'])])) {
                throw new DomainValidationException('La copia contiene eventos huérfanos sin suscripción.');
            }
        }

        try {
            PaymentLedger::balances($payments);
        } catch (DomainConflictException $e) {
            throw new DomainValidationException('La copia contiene cobros duplicados o devoluciones no conciliables.', 0, $e);
        }

        return [
            'version' => self::BACKUP_VERSION,
            'subscriptions' => $subscriptions,
            'payments' => $payments,
            'subscription_events' => $events,
            'payment_methods' => $methods,
            'budgets' => $budgets,
            'savings_recommendations' => $decisions,
            'settings' => $settings,
        ];
    }

    /**
     * @param array<string, mixed> $current
     * @param list<array<string, mixed>> $attachments
     * @param array<string, mixed> $incoming
     * @return array{added: int, kept: int, removed: int, blocked: int}
     */
    public static function restoreImpact(array $current, array $attachments, array $incoming): array
    {
        $before = [];
        foreach ($current['subscriptions'] ?? [] as $s) {
            $before[strtolower((string) $s['id'])] = true;
        }
        $after = [];
        $kept = 0;
        foreach ($incoming['subscriptions'] ?? [] as $s) {
            $id = strtolower((string) $s['id']);
            $after[$id] = true;
            if (isset($before[$id])) {
                ++$kept;
            }
        }
        $blocked = 0;
        foreach ($attachments as $a) {
            $subId = strtolower((string) ($a['sub'] ?? ''));
            if (!isset($after[$subId])) {
                ++$blocked;
            }
        }

        return [
            'added' => \count($after) - $kept,
            'kept' => $kept,
            'removed' => \count($before) - $kept,
            'blocked' => $blocked,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultSettings(): array
    {
        return [
            'name' => '',
            'country' => 'España',
            'lang' => 'es',
            'currency' => 'EUR',
            'zone' => 'Europe/Madrid',
            'theme' => 'system',
            'first' => '1',
            'format' => 'local',
            'budget' => '0',
            'yearly' => '0',
            'goal' => '0',
            'reduce' => '0',
            'categories' => '',
            'tags' => '',
            'done' => false,
            'email' => false,
            'push' => false,
            'weekly' => false,
            'monthly' => false,
            'days' => '0,1,3',
            'thresholds' => '50,75,90,100',
            'modules' => ['trend', 'categories', 'upcoming', 'expensive', 'alerts'],
            'manual' => ['EUR' => '1'],
            'rateDate' => '',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateSubscription(array $input): array
    {
        $id = self::requireUuid($input, 'id');
        $name = self::safeText($input, 'name', 100, true);
        $price = self::requireMoney($input, 'price');
        $currency = self::requireEnum($input, 'currency', Currency::values());
        $period = self::requireEnum($input, 'period', BillingPeriod::values());
        $state = self::requireEnum($input, 'state', SubscriptionState::values());
        $start = self::requireDate($input, 'start');
        $next = self::requireDate($input, 'next');
        $end = self::optionalDate($input, 'end');
        $deadline = self::optionalDate($input, 'deadline');
        $trial = self::optionalDate($input, 'trial');
        $category = self::safeText($input, 'category', 100, false, 'Otros');
        $provider = self::safeText($input, 'provider', 100);
        $tax = self::optionalMoneyWithDefault($input, 'tax', '0');
        if (BigDecimal::of($tax)->isGreaterThan(100)) {
            throw new DomainValidationException('El impuesto no puede superar el 100%.');
        }
        $discount = self::optionalMoneyWithDefault($input, 'discount', '0');
        $until = self::optionalDate($input, 'until');
        $interval = (int) ($input['interval'] ?? 1);
        if ($interval < 1 || $interval > 3650) {
            throw new DomainValidationException('El intervalo debe estar entre 1 y 3650.');
        }
        $auto = self::optionalBool($input, 'auto', true);
        $archived = self::optionalBool($input, 'archived', false);
        $method = self::safeText($input, 'method', 100);
        $account = self::safeText($input, 'account', 100);
        $plan = self::safeText($input, 'plan', 100);
        $notes = self::safeText($input, 'notes', 2000);
        $description = self::safeText($input, 'description', 2000);
        $tags = self::safeText($input, 'tags', 2000);
        $people = self::safeText($input, 'people', 2000);
        $usage = self::optionalEnum($input, 'usage', UsageLevel::values(), 'unknown');
        $rating = (int) ($input['rating'] ?? 0);
        if ($rating < 0 || $rating > 5) {
            throw new DomainValidationException('La valoración debe estar entre 0 y 5.');
        }
        $url = trim((string) ($input['url'] ?? ''));
        if ($url !== '' && (\strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false || !str_starts_with($url, 'https://'))) {
            throw new DomainValidationException('La URL debe utilizar HTTPS.');
        }
        $days = (string) ($input['days'] ?? '');
        if ($days !== '' && preg_match(self::OFFSETS_REGEX, $days) !== 1) {
            throw new DomainValidationException('Lista de anticipos inválida.');
        }
        $annual = (string) ($input['annual'] ?? '');
        if ($annual !== '' && !MoneyMath::isValidMoney($annual)) {
            throw new DomainValidationException('Importe anual inválido.');
        }
        $shareable = self::optionalBool($input, 'shareable', false);
        $individual = (string) ($input['individual'] ?? '');
        if ($individual !== '' && !MoneyMath::isValidMoney($individual)) {
            throw new DomainValidationException('Importe individual inválido.');
        }

        $priceDecimal = BigDecimal::of($price);
        if (
            $next < $start
            || ($end !== '' && $end < $start)
            || ($discount !== '' && BigDecimal::of($discount)->isGreaterThan($priceDecimal))
            || ($individual !== '' && BigDecimal::of($individual)->isGreaterThan($priceDecimal))
            || ($state === 'trial' && $trial === '')
            || ($state === 'ending' && $end === '')
            || ($period === 'prepaid' && $end === '')
        ) {
            throw new DomainValidationException('Reglas de coherencia de suscripción incumplidas.');
        }

        return [
            'id' => $id,
            'name' => $name,
            'price' => $price,
            'currency' => $currency,
            'period' => $period,
            'state' => $state,
            'start' => $start,
            'next' => $next,
            'end' => $end,
            'deadline' => $deadline,
            'trial' => $trial,
            'category' => $category,
            'provider' => $provider,
            'tax' => $tax,
            'discount' => $discount,
            'until' => $until,
            'interval' => $interval,
            'auto' => $auto,
            'archived' => $archived,
            'method' => $method,
            'account' => $account,
            'plan' => $plan,
            'notes' => $notes,
            'description' => $description,
            'tags' => $tags,
            'people' => $people,
            'usage' => $usage,
            'rating' => $rating,
            'url' => $url,
            'days' => $days,
            'annual' => $annual,
            'shareable' => $shareable,
            'individual' => $individual,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validatePayment(array $input): array
    {
        $rates = self::validateManualRates(self::requireArray($input, 'rates'));

        return [
            'id' => self::requireUuid($input, 'id'),
            'sub' => self::requireUuid($input, 'sub'),
            'kind' => self::requireEnum($input, 'kind', PaymentKind::values()),
            'due' => self::requireDate($input, 'due'),
            'date' => self::requireDate($input, 'date'),
            'amount' => self::requireMoney($input, 'amount'),
            'currency' => self::requireEnum($input, 'currency', Currency::values()),
            'rates' => $rates,
            'rateDate' => self::optionalDate($input, 'rateDate'),
            'method' => self::safeText($input, 'method', 100),
            'provider' => self::safeText($input, 'provider', 100),
            'category' => self::safeText($input, 'category', 100),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateEvent(array $input): array
    {
        return [
            'id' => self::requireUuid($input, 'id'),
            'sub' => self::requireUuid($input, 'sub'),
            'date' => self::requireDate($input, 'date'),
            'action' => self::safeText($input, 'action', 100),
            'before' => self::safeText($input, 'before', 100),
            'after' => self::safeText($input, 'after', 100),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateMethod(array $input): array
    {
        $name = self::safeText($input, 'name', 100, true);
        $type = self::safeText($input, 'type', 100);
        $bank = self::safeText($input, 'bank', 100);
        $last = (string) ($input['last'] ?? '');
        if (preg_match('/^(\d{4})?$/', $last) !== 1) {
            throw new DomainValidationException('Solo se permiten los últimos 4 dígitos.');
        }
        $expiry = (string) ($input['expiry'] ?? '');
        if (preg_match('/^(?:[0-9]{4}-(?:0[1-9]|1[0-2]))?$/', $expiry) !== 1) {
            throw new DomainValidationException('Caducidad inválida (usa YYYY-MM).');
        }
        $color = (string) ($input['color'] ?? '');
        if (preg_match('/^#[a-f0-9]{6}$/i', $color) !== 1) {
            throw new DomainValidationException('Color hexadecimal inválido.');
        }
        if (SensitiveTextGuard::containsCombinedMethodDigits($name, $bank, $type, $expiry)) {
            throw new DomainValidationException('No introduzcas números de tarjeta ni secuencias bancarias largas.');
        }

        return [
            'id' => self::requireUuid($input, 'id'),
            'name' => $name,
            'type' => $type,
            'bank' => $bank,
            'last' => $last,
            'expiry' => $expiry,
            'color' => $color,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateBudget(array $input): array
    {
        return [
            'id' => self::requireUuid($input, 'id'),
            'category' => self::safeText($input, 'category', 100),
            'amount' => self::requireMoney($input, 'amount'),
            'date' => self::requireDate($input, 'date'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateDecision(array $input): array
    {
        return [
            'id' => self::requireUuid($input, 'id'),
            'key' => self::safeText($input, 'key', 100),
            'until' => self::requireDate($input, 'until'),
            'action' => self::requireEnum($input, 'action', DecisionAction::values()),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validateSettings(array $input): array
    {
        $zone = self::safeText($input, 'zone', 100, true);
        if (!CivilDate::isValidTimeZone($zone)) {
            throw new DomainValidationException('Zona horaria inválida.');
        }
        $reduce = self::requireMoney($input, 'reduce');
        if (BigDecimal::of($reduce)->isGreaterThan(100)) {
            throw new DomainValidationException('El porcentaje de reducción no puede superar 100.');
        }
        $days = (string) ($input['days'] ?? '');
        if (preg_match(self::OFFSETS_REGEX, $days) !== 1) {
            throw new DomainValidationException('Anticipos de aviso inválidos.');
        }
        $thresholds = (string) ($input['thresholds'] ?? '');
        if (preg_match(self::OFFSETS_REGEX, $thresholds) !== 1) {
            throw new DomainValidationException('Umbrales de presupuesto inválidos.');
        }
        foreach (explode(',', $thresholds) as $n) {
            $val = (int) trim($n);
            if ($val <= 0 || $val > 100) {
                throw new DomainValidationException('Cada umbral debe estar entre 1 y 100.');
            }
        }
        $allowedModules = ['trend', 'categories', 'upcoming', 'expensive', 'alerts'];
        $rawModules = $input['modules'] ?? [];
        if (!\is_array($rawModules) || \count($rawModules) > 5) {
            throw new DomainValidationException('Lista de módulos inválida.');
        }
        $modules = [];
        foreach ($rawModules as $m) {
            if (!\is_string($m) || !\in_array($m, $allowedModules, true) || \in_array($m, $modules, true)) {
                throw new DomainValidationException('Módulo inválido o duplicado.');
            }
            $modules[] = $m;
        }

        return [
            'name' => self::safeText($input, 'name', 100),
            'country' => self::safeText($input, 'country', 100),
            'lang' => self::requireEnum($input, 'lang', ['es', 'en']),
            'currency' => self::requireEnum($input, 'currency', Currency::values()),
            'zone' => $zone,
            'theme' => self::requireEnum($input, 'theme', ['system', 'light', 'dark']),
            'first' => self::requireEnum($input, 'first', ['0', '1']),
            'format' => self::requireEnum($input, 'format', ['local', 'ISO']),
            'budget' => self::requireMoney($input, 'budget'),
            'yearly' => self::requireMoney($input, 'yearly'),
            'goal' => self::requireMoney($input, 'goal'),
            'reduce' => $reduce,
            'categories' => self::safeText($input, 'categories', 2000),
            'tags' => self::safeText($input, 'tags', 2000),
            'done' => self::requireBool($input, 'done'),
            'email' => self::requireBool($input, 'email'),
            'push' => self::requireBool($input, 'push'),
            'weekly' => self::requireBool($input, 'weekly'),
            'monthly' => self::requireBool($input, 'monthly'),
            'days' => $days,
            'thresholds' => $thresholds,
            'modules' => $modules,
            'manual' => self::validateManualRates(self::requireArray($input, 'manual')),
            'rateDate' => self::optionalDate($input, 'rateDate'),
        ];
    }

    /**
     * @param array<string, mixed> $rates
     * @return array<string, string>
     */
    public static function validateManualRates(array $rates): array
    {
        if (($rates['EUR'] ?? null) !== '1') {
            throw new DomainValidationException('La tasa base EUR debe ser exactamente "1".');
        }
        $clean = ['EUR' => '1'];
        foreach (['USD', 'GBP'] as $code) {
            if (\array_key_exists($code, $rates) && $rates[$code] !== null && $rates[$code] !== '') {
                $val = (string) $rates[$code];
                if (!MoneyMath::isValidRate($val)) {
                    throw new DomainValidationException(sprintf('Tasa inválida para %s.', $code));
                }
                $clean[$code] = $val;
            }
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $input
     * @param callable(array<string, mixed>): array<string, mixed> $validator
     * @return list<array<string, mixed>>
     */
    private static function validateList(array $input, string $key, int $max, callable $validator): array
    {
        $rows = $input[$key] ?? null;
        if (!\is_array($rows) || \count($rows) > $max) {
            throw new DomainValidationException(sprintf('Colección %s inválida o excede límite.', $key));
        }
        $out = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                throw new DomainValidationException(sprintf('Elemento inválido en %s.', $key));
            }
            $out[] = $validator($row);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function requireArray(array $input, string $key): array
    {
        if (!\is_array($input[$key] ?? null)) {
            throw new DomainValidationException(sprintf('Falta objeto obligatorio: %s', $key));
        }

        return $input[$key];
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function requireUuid(array $input, string $key): string
    {
        $val = (string) ($input[$key] ?? '');
        if (preg_match(self::UUID_REGEX, $val) !== 1) {
            throw new DomainValidationException(sprintf('UUID inválido en %s.', $key));
        }

        return strtolower($val);
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function safeText(array $input, string $key, int $max, bool $nonEmpty = false, string $default = ''): string
    {
        $raw = \array_key_exists($key, $input) ? $input[$key] : $default;
        if (!\is_string($raw)) {
            throw new DomainValidationException(sprintf('Texto inválido en %s.', $key));
        }
        $val = trim($raw);
        if (SensitiveTextGuard::containsNullByte($val)) {
            throw new DomainValidationException(sprintf('Byte nulo no permitido en %s.', $key));
        }
        if (mb_strlen($val) > $max || ($nonEmpty && $val === '')) {
            throw new DomainValidationException(sprintf('Longitud inválida en %s.', $key));
        }
        if (SensitiveTextGuard::containsCardLikeSequence($val)) {
            throw new DomainValidationException(sprintf('Secuencia numérica sensible rechazada en %s.', $key));
        }

        return $val;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function requireMoney(array $input, string $key): string
    {
        $val = (string) ($input[$key] ?? '');
        if (!MoneyMath::isValidMoney($val)) {
            throw new DomainValidationException(sprintf('Importe inválido en %s.', $key));
        }

        return $val;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function optionalMoneyWithDefault(array $input, string $key, string $default): string
    {
        $val = \array_key_exists($key, $input) ? (string) $input[$key] : $default;
        if (!MoneyMath::isValidMoney($val)) {
            throw new DomainValidationException(sprintf('Importe inválido en %s.', $key));
        }

        return $val;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function requireDate(array $input, string $key): string
    {
        return CivilDate::assertValid((string) ($input[$key] ?? ''));
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function optionalDate(array $input, string $key): string
    {
        $val = (string) ($input[$key] ?? '');
        if ($val === '') {
            return '';
        }

        return CivilDate::assertValid($val);
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private static function requireEnum(array $input, string $key, array $allowed): string
    {
        $val = (string) ($input[$key] ?? '');
        if (!\in_array($val, $allowed, true)) {
            throw new DomainValidationException(sprintf('Valor no permitido en %s.', $key));
        }

        return $val;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private static function optionalEnum(array $input, string $key, array $allowed, string $default): string
    {
        $val = \array_key_exists($key, $input) ? (string) $input[$key] : $default;
        if (!\in_array($val, $allowed, true)) {
            throw new DomainValidationException(sprintf('Valor no permitido en %s.', $key));
        }

        return $val;
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function requireBool(array $input, string $key): bool
    {
        if (!\is_bool($input[$key] ?? null)) {
            throw new DomainValidationException(sprintf('Booleano inválido en %s.', $key));
        }

        return $input[$key];
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function optionalBool(array $input, string $key, bool $default): bool
    {
        if (!\array_key_exists($key, $input)) {
            return $default;
        }
        if (!\is_bool($input[$key])) {
            throw new DomainValidationException(sprintf('Booleano inválido en %s.', $key));
        }

        return $input[$key];
    }
}
