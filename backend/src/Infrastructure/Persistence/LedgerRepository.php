<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Finance\BackupValidator;
use Doctrine\DBAL\Connection;

final class LedgerRepository
{
    /**
     * Lee el libro privado completo bajo la sesión RLS 'authenticated'.
     *
     * @return array{
     *     settings: array<string, mixed>,
     *     subscriptions: list<array<string, mixed>>,
     *     payments: list<array<string, mixed>>,
     *     subscription_events: list<array<string, mixed>>,
     *     payment_methods: list<array<string, mixed>>,
     *     budgets: list<array<string, mixed>>,
     *     savings_recommendations: list<array<string, mixed>>
     * }
     */
    public function readBook(Connection $conn, string $uid): array
    {
        $settingsRaw = $conn->fetchOne(
            'SELECT data FROM user_settings WHERE uid = :uid',
            ['uid' => $uid],
        );
        /** @var array<string, mixed> $settings */
        $settings = \is_string($settingsRaw)
            ? (json_decode($settingsRaw, true) ?: BackupValidator::defaultSettings())
            : BackupValidator::defaultSettings();

        $book = [
            'settings' => $settings,
            'subscriptions' => [],
            'payments' => [],
            'subscription_events' => [],
            'payment_methods' => [],
            'budgets' => [],
            'savings_recommendations' => [],
        ];

        foreach (PrivateTable::all() as $table) {
            $rows = $conn->fetchFirstColumn(
                sprintf('SELECT data FROM %s WHERE uid = :uid', $table->value),
                ['uid' => $uid],
            );
            $decoded = [];
            foreach ($rows as $json) {
                $item = json_decode((string) $json, true);
                if (\is_array($item)) {
                    $decoded[] = $item;
                }
            }
            $book[$table->value] = $decoded;
        }

        return $book;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSubscription(Connection $conn, string $uid, string $subId): ?array
    {
        $raw = $conn->fetchOne(
            'SELECT data FROM subscriptions WHERE uid = :uid AND id = :id',
            ['uid' => $uid, 'id' => strtolower($subId)],
        );
        if (!\is_string($raw)) {
            return null;
        }
        $decoded = json_decode($raw, true);

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $item
     */
    public function putSettings(Connection $conn, string $uid, array $item): void
    {
        $conn->executeStatement(
            'INSERT INTO user_settings(uid, data) VALUES (:uid, :data) ON CONFLICT (uid) DO UPDATE SET data = excluded.data',
            [
                'uid' => $uid,
                'data' => json_encode($item, JSON_THROW_ON_ERROR),
            ],
        );
    }

    /**
     * @param array<string, mixed> $item
     */
    public function putItem(Connection $conn, string $uid, PrivateTable $table, array $item): void
    {
        $id = strtolower((string) ($item['id'] ?? ''));
        if ($id === '') {
            throw new DomainConflictException('Falta identificador del elemento.');
        }

        $json = json_encode($item, JSON_THROW_ON_ERROR);
        if ($table->hasSubscriptionForeignKey()) {
            $subId = strtolower((string) ($item['sub'] ?? ''));
            $conn->executeStatement(
                sprintf('INSERT INTO %s(uid, id, sub, data) VALUES (:uid, :id, :sub, :data)', $table->value),
                ['uid' => $uid, 'id' => $id, 'sub' => $subId, 'data' => $json],
            );

            return;
        }

        $conn->executeStatement(
            sprintf(
                'INSERT INTO %s(uid, id, data) VALUES (:uid, :id, :data) ON CONFLICT (uid, id) DO UPDATE SET data = excluded.data',
                $table->value,
            ),
            ['uid' => $uid, 'id' => $id, 'data' => $json],
        );
    }

    /**
     * @param list<string> $ids
     */
    public function deleteSubscriptions(Connection $conn, string $uid, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $normalized = array_map('strtolower', $ids);

        return (int) $conn->executeStatement(
            'DELETE FROM subscriptions WHERE uid = :uid AND id = ANY(CAST(:ids AS uuid[]))',
            ['uid' => $uid, 'ids' => '{'.implode(',', $normalized).'}'],
        );
    }

    public function deletePaymentMethod(Connection $conn, string $uid, string $methodId): int
    {
        return (int) $conn->executeStatement(
            'DELETE FROM payment_methods WHERE uid = :uid AND id = :id',
            ['uid' => $uid, 'id' => strtolower($methodId)],
        );
    }

    public function insertImportRecord(Connection $conn, string $uid, int $count, string $date): void
    {
        $conn->executeStatement(
            'INSERT INTO imports(uid, id, data) VALUES (:uid, gen_random_uuid(), :data)',
            [
                'uid' => $uid,
                'data' => json_encode(['n' => $count, 'date' => $date], JSON_THROW_ON_ERROR),
            ],
        );
    }

    /**
     * Restauración transaccional con protección frente a borrado de servicios con adjuntos.
     *
     * @param array<string, mixed> $validatedBackup
     */
    public function restoreBook(Connection $conn, string $uid, array $validatedBackup): void
    {
        /** @var list<array<string, mixed>> $subs */
        $subs = $validatedBackup['subscriptions'];
        $keepIds = array_map(static fn (array $x): string => strtolower((string) $x['id']), $subs);
        $keepArrayLiteral = '{'.implode(',', $keepIds).'}';

        // Bloquea filas omitidas para serializar con subidas concurrentes de adjuntos.
        $conn->fetchFirstColumn(
            'SELECT id FROM subscriptions WHERE uid = :uid AND NOT (id = ANY(CAST(:keep AS uuid[]))) FOR UPDATE',
            ['uid' => $uid, 'keep' => $keepArrayLiteral],
        );

        $hasBlocked = (bool) $conn->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM attachments WHERE uid = :uid AND NOT (sub = ANY(CAST(:keep AS uuid[]))))',
            ['uid' => $uid, 'keep' => $keepArrayLiteral],
        );
        if ($hasBlocked) {
            throw new DomainConflictException('La restauración omitiría servicios con archivos adjuntos.');
        }

        foreach (PrivateTable::all() as $table) {
            if ($table !== PrivateTable::SUBSCRIPTIONS) {
                $conn->executeStatement(
                    sprintf('DELETE FROM %s WHERE uid = :uid', $table->value),
                    ['uid' => $uid],
                );
            }
        }
        $conn->executeStatement(
            'DELETE FROM subscriptions WHERE uid = :uid AND NOT (id = ANY(CAST(:keep AS uuid[])))',
            ['uid' => $uid, 'keep' => $keepArrayLiteral],
        );

        foreach (PrivateTable::all() as $table) {
            /** @var list<array<string, mixed>> $rows */
            $rows = $validatedBackup[$table->value] ?? [];
            foreach ($rows as $row) {
                $this->putItem($conn, $uid, $table, $row);
            }
        }

        /** @var array<string, mixed> $settings */
        $settings = $validatedBackup['settings'];
        $this->putSettings($conn, $uid, $settings);
    }

    /**
     * @return list<array{id: string, sub: string, data: array<string, mixed>}>
     */
    public function listAttachments(Connection $conn, string $uid): array
    {
        $rows = $conn->fetchAllAssociative(
            'SELECT id, sub, data FROM attachments WHERE uid = :uid ORDER BY created DESC',
            ['uid' => $uid],
        );
        $out = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['data'], true);
            $out[] = [
                'id' => strtolower((string) $row['id']),
                'sub' => strtolower((string) $row['sub']),
                'data' => \is_array($data) ? $data : [],
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCatalogProviders(Connection $conn): array
    {
        return $conn->fetchAllAssociative('SELECT name, domain, category FROM providers ORDER BY name');
    }

    /**
     * @return list<array{name: string}>
     */
    public function listDefaults(Connection $conn): array
    {
        /** @var list<array{name: string}> */
        return $conn->fetchAllAssociative('SELECT name FROM defaults ORDER BY name');
    }

    /**
     * @return list<array{name: string, enabled: bool}>
     */
    public function listFeatureFlags(Connection $conn): array
    {
        $rows = $conn->fetchAllAssociative('SELECT name, enabled FROM feature_flags ORDER BY name');

        return array_map(
            static fn (array $r): array => ['name' => (string) $r['name'], 'enabled' => (bool) $r['enabled']],
            $rows,
        );
    }

    /**
     * @return list<array{id: string, limits: array<string, int>}>
     */
    public function listPlans(Connection $conn): array
    {
        $rows = $conn->fetchAllAssociative('SELECT id, limits FROM plans ORDER BY id');
        $out = [];
        foreach ($rows as $r) {
            $limitsRaw = json_decode((string) $r['limits'], true);
            /** @var array<string, int> $limits */
            $limits = \is_array($limitsRaw) ? array_map('intval', $limitsRaw) : [];
            $out[] = ['id' => (string) $r['id'], 'limits' => $limits];
        }

        return $out;
    }

    public function hasSubscription(Connection $conn, string $uid, string $subId): bool
    {
        return (bool) $conn->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM sc.subscriptions WHERE uid = :uid AND id = :id)',
            ['uid' => $uid, 'id' => strtolower($subId)],
        );
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function insertAttachment(Connection $conn, string $uid, string $id, string $subId, array $meta): void
    {
        $conn->executeStatement(
            'INSERT INTO sc.attachments(uid, id, sub, data) VALUES (:uid, :id, :sub, :data)',
            [
                'uid' => $uid,
                'id' => strtolower($id),
                'sub' => strtolower($subId),
                'data' => json_encode($meta, JSON_THROW_ON_ERROR),
            ],
        );
    }

    /**
     * @return array{id: string, sub: string, data: array<string, mixed>}|null
     */
    public function getAttachment(Connection $conn, string $uid, string $id): ?array
    {
        $row = $conn->fetchAssociative(
            'SELECT id, sub, data FROM sc.attachments WHERE uid = :uid AND id = :id',
            ['uid' => $uid, 'id' => strtolower($id)],
        );
        if ($row === false) {
            return null;
        }
        $data = json_decode((string) $row['data'], true);

        return [
            'id' => strtolower((string) $row['id']),
            'sub' => strtolower((string) $row['sub']),
            'data' => \is_array($data) ? $data : [],
        ];
    }

    public function deleteAttachment(Connection $conn, string $uid, string $id): void
    {
        $conn->executeStatement(
            'DELETE FROM sc.attachments WHERE uid = :uid AND id = :id',
            ['uid' => $uid, 'id' => strtolower($id)],
        );
    }
}
