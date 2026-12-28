<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification;

use App\Domain\Finance\CivilDate;
use App\Domain\Finance\InsightsEngine;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\NotificationRepository;
use App\Infrastructure\Storage\StorageClientInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class ReminderJobRunner
{
    public function __construct(
        private Connection $connection,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private NotificationRepository $notifications,
        private ExchangeRateService $exchangeRates,
        private StorageClientInterface $storage,
        private EmailSenderInterface $emailSender,
        private PushSenderInterface $pushSender,
    ) {
    }

    /**
     * Ejecuta el ciclo de mantenimiento y recordatorios equivalente a app/api/cron/route.ts.
     *
     * @return array{jobId: string, errors: int, processed: int, cleanedFiles: int}
     */
    public function run(?\DateTimeImmutable $now = null): array
    {
        $jobId = (string) $this->connection->fetchOne('INSERT INTO sc.jobs DEFAULT VALUES RETURNING id');
        $errors = 0;
        $processed = 0;
        $cleanedFiles = 0;

        // 1) Limpiar objetos huérfanos de Storage encolados por trigger attachment_cleanup.
        $stale = array_map(
            'strval',
            $this->connection->fetchFirstColumn('SELECT path FROM sc.storage_cleanup ORDER BY queued LIMIT 100'),
        );
        if ($stale !== []) {
            try {
                $this->storage->remove($stale);
                $escaped = array_map(
                    static fn (string $p): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $p).'"',
                    $stale,
                );
                $this->connection->executeStatement(
                    'DELETE FROM sc.storage_cleanup WHERE path = ANY(CAST(:paths AS text[]))',
                    ['paths' => '{'.implode(',', $escaped).'}'],
                );
                $cleanedFiles = \count($stale);
            } catch (\Throwable) {
                ++$errors;
            }
        }

        // 2) Obtener tasas de cambio del BCE y purgar rate-limit e invitaciones caducadas.
        $fx = $this->exchangeRates->getRates(null, $now);
        $this->connection->executeStatement("DELETE FROM sc.throttle WHERE minute < now() - interval '1 day'");
        $this->connection->executeStatement('DELETE FROM sc.group_invitations WHERE expires < now()');

        // 3) Generar avisos idempotentes por cuenta según su zona horaria civil.
        $userIds = array_map(
            'strval',
            $this->connection->fetchFirstColumn('SELECT id FROM sc.profiles WHERE NOT suspended'),
        );
        foreach ($userIds as $uid) {
            try {
                $this->tx->inSystemTransaction(function (Connection $conn) use ($uid, $fx, $now): void {
                    $book = $this->ledger->readBook($conn, $uid);
                    $settings = $book['settings'];
                    $day = CivilDate::today((string) ($settings['zone'] ?? 'Europe/Madrid'), $now);
                    $rateDate = (string) ($settings['rateDate'] ?? '');
                    /** @var array<string, string|null> $manual */
                    $manual = \is_array($settings['manual'] ?? null) ? $settings['manual'] : ['EUR' => '1'];
                    $rates = $rateDate !== '' ? $manual : $fx['rates'];

                    $deviceIds = [];
                    if (!empty($settings['push'])) {
                        $deviceIds = array_map(
                            'strval',
                            $conn->fetchFirstColumn('SELECT id FROM sc.push_devices WHERE uid = :uid', ['uid' => $uid]),
                        );
                    }

                    $channels = ['app'];
                    if (!empty($settings['email'])) {
                        $channels[] = 'email';
                    }
                    foreach ($deviceIds as $devId) {
                        $channels[] = 'push'.$devId;
                    }

                    foreach (InsightsEngine::notices($book, $day, $rates) as $notice) {
                        foreach ($channels as $channel) {
                            $inserted = $this->notifications->enqueueDelivery($conn, $uid, $notice['key'], $channel, $notice['body']);
                            if ($inserted && $channel === 'app') {
                                $this->notifications->insertInAppNotification($conn, $uid, $notice['body'], $day);
                                $this->notifications->markDeliverySent($conn, $uid, $notice['key'], 'app');
                            }
                        }
                    }
                });
            } catch (\Throwable) {
                ++$errors;
            }
        }

        // 4) Reclamar hasta 100 entregas pendientes con SKIP LOCKED y enviarlas.
        $pending = $this->notifications->claimPendingDeliveries($this->connection, 100);
        foreach ($pending as $row) {
            ++$processed;
            try {
                $userRow = $this->connection->fetchAssociative(
                    'SELECT p.email, s.data FROM sc.profiles p JOIN sc.user_settings s ON s.uid = p.id WHERE p.id = :uid AND NOT p.suspended',
                    ['uid' => $row['uid']],
                );
                if ($userRow !== false) {
                    $settings = json_decode((string) $userRow['data'], true);
                    if (!\is_array($settings)) {
                        $settings = [];
                    }
                    if ($row['channel'] === 'email' && !empty($settings['email'])) {
                        $idempotencyKey = hash('sha256', $row['uid'].$row['key']);
                        $this->emailSender->send((string) $userRow['email'], 'Subly', $row['body'], $idempotencyKey);
                    } elseif (str_starts_with($row['channel'], 'push') && !empty($settings['push'])) {
                        $deviceId = substr($row['channel'], 4);
                        $deviceJson = $this->connection->fetchOne(
                            'SELECT data FROM sc.push_devices WHERE uid = :uid AND id = :id',
                            ['uid' => $row['uid'], 'id' => $deviceId],
                        );
                        if (\is_string($deviceJson)) {
                            $device = json_decode($deviceJson, true);
                            if (
                                \is_array($device)
                                && isset($device['endpoint'], $device['keys']['auth'], $device['keys']['p256dh'])
                                && \is_string($device['endpoint'])
                            ) {
                                /** @var array{endpoint: string, keys: array{auth: string, p256dh: string}} $device */
                                $this->pushSender->send($device, $row['key']);
                            }
                        }
                    }
                }
                $this->notifications->markDeliverySent($this->connection, $row['uid'], $row['key'], $row['channel']);
            } catch (\Throwable) {
                ++$errors;
            }
        }

        $this->connection->executeStatement(
            'UPDATE sc.jobs SET finished = now(), errors = :errors WHERE id = :id',
            ['errors' => $errors, 'id' => $jobId],
            ['errors' => ParameterType::INTEGER],
        );

        return [
            'jobId' => strtolower($jobId),
            'errors' => $errors,
            'processed' => $processed,
            'cleanedFiles' => $cleanedFiles,
        ];
    }
}
