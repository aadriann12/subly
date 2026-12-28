<?php

declare(strict_types=1);

namespace App\Domain\Finance;

final class ChangeTracker
{
    private const TRACKED_FIELDS = [
        'price',
        'state',
        'plan',
        'period',
        'currency',
        'archived',
        'next',
    ];

    /**
     * Registra cambios relevantes entre versiones de una suscripción para no reescribir historial.
     *
     * @param array<string, mixed>|null $old
     * @param array<string, mixed> $new
     * @return list<array{id: string, sub: string, date: string, action: string, before: string, after: string}>
     */
    public static function diff(?array $old, array $new, string $zone, ?\DateTimeImmutable $now = null): array
    {
        if ($old === null) {
            return [];
        }

        $today = CivilDate::today($zone, $now);
        $events = [];

        foreach (self::TRACKED_FIELDS as $field) {
            $before = self::stringify($old[$field] ?? '');
            $after = self::stringify($new[$field] ?? '');
            if ($before !== $after) {
                $events[] = [
                    'id' => self::uuidV4(),
                    'sub' => strtolower((string) ($new['id'] ?? '')),
                    'date' => $today,
                    'action' => $field,
                    'before' => mb_substr($before, 0, 100),
                    'after' => mb_substr($after, 0, 100),
                ];
            }
        }

        return $events;
    }

    private static function stringify(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (\is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
