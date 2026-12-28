<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final class NotificationRepository
{
    /**
     * @return list<array{id: string, data: array<string, mixed>}>
     */
    public function listForUser(Connection $conn, string $uid): array
    {
        $rows = $conn->fetchAllAssociative(
            "SELECT id, data FROM notifications WHERE uid = :uid ORDER BY (data->>'date') DESC LIMIT 200",
            ['uid' => $uid],
        );
        $out = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['data'], true);
            $out[] = [
                'id' => strtolower((string) $row['id']),
                'data' => \is_array($data) ? $data : [],
            ];
        }

        return $out;
    }

    public function clearForUser(Connection $conn, string $uid): void
    {
        $conn->executeStatement('DELETE FROM notifications WHERE uid = :uid', ['uid' => $uid]);
    }

    /**
     * @param array{endpoint: string, keys: array{auth: string, p256dh: string}} $device
     */
    public function registerPushDevice(Connection $conn, string $uid, array $device): void
    {
        $conn->executeStatement(
            "DELETE FROM push_devices WHERE uid = :uid AND data->>'endpoint' = :endpoint",
            ['uid' => $uid, 'endpoint' => $device['endpoint']],
        );
        $conn->executeStatement(
            'INSERT INTO push_devices(uid, id, data) VALUES (:uid, gen_random_uuid(), :data)',
            ['uid' => $uid, 'data' => json_encode($device, JSON_THROW_ON_ERROR)],
        );
    }

    public function enqueueDelivery(Connection $conn, string $uid, string $key, string $channel, string $body): bool
    {
        $affected = (int) $conn->executeStatement(
            'INSERT INTO sc.notification_deliveries(uid, key, channel, body) VALUES (:uid, :key, :channel, :body) ON CONFLICT DO NOTHING',
            ['uid' => $uid, 'key' => $key, 'channel' => $channel, 'body' => $body],
        );

        return $affected > 0;
    }

    public function insertInAppNotification(Connection $conn, string $uid, string $body, string $date): void
    {
        $conn->executeStatement(
            'INSERT INTO sc.notifications(uid, id, data) VALUES (:uid, gen_random_uuid(), :data)',
            ['uid' => $uid, 'data' => json_encode(['body' => $body, 'date' => $date], JSON_THROW_ON_ERROR)],
        );
    }

    public function markDeliverySent(Connection $conn, string $uid, string $key, string $channel): void
    {
        $conn->executeStatement(
            'UPDATE sc.notification_deliveries SET sent = now() WHERE uid = :uid AND key = :key AND channel = :channel',
            ['uid' => $uid, 'key' => $key, 'channel' => $channel],
        );
    }

    /**
     * Reclama hasta 100 entregas pendientes usando FOR UPDATE SKIP LOCKED para concurrencia segura.
     *
     * @return list<array{uid: string, key: string, channel: string, body: string, attempts: int}>
     */
    public function claimPendingDeliveries(Connection $conn, int $limit = 100): array
    {
        $rows = $conn->fetchAllAssociative(
            <<<'SQL'
            UPDATE sc.notification_deliveries
            SET attempts = attempts + 1,
                retry = now() + interval '10 minutes' * (attempts + 1)
            WHERE (uid, key, channel) IN (
                SELECT uid, key, channel
                FROM sc.notification_deliveries
                WHERE sent IS NULL AND attempts < 5 AND retry <= now()
                LIMIT :limit
                FOR UPDATE SKIP LOCKED
            )
            RETURNING uid, key, channel, body, attempts
            SQL,
            ['limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(
            static fn (array $r): array => [
                'uid' => strtolower((string) $r['uid']),
                'key' => (string) $r['key'],
                'channel' => (string) $r['channel'],
                'body' => (string) $r['body'],
                'attempts' => (int) $r['attempts'],
            ],
            $rows,
        );
    }
}
