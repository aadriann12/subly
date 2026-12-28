<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Finance\BackupValidator;
use Symfony\Component\Uid\Uuid;

final class BackupRestoreApiTest extends PostgresTestCase
{
    public function testExportPreviewBlocksOmittedAttachmentAndRestoreRollsBackOnFailure(): void
    {
        $user = $this->createTestUser('Alice');
        $sub = $this->sampleSubscription(['name' => 'KeepMe']);
        $this->apiRequest('POST', '/api/v1/subscriptions', $user['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);

        // Inserta un adjunto real para proteger el servicio ante restauración vacía.
        $fileId = strtolower(Uuid::v4()->toRfc4122());
        $this->client->request('POST', '/api/v1/files/'.$fileId.'?sub='.$sub['id'], server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$user['token'],
            'CONTENT_TYPE' => 'application/pdf',
        ], content: "%PDF-1.4\n%%EOF");
        self::assertResponseStatusCodeSame(201);

        $emptyBackup = [
            'version' => 1,
            'subscriptions' => [],
            'payments' => [],
            'subscription_events' => [],
            'payment_methods' => [],
            'budgets' => [],
            'savings_recommendations' => [],
            'settings' => BackupValidator::defaultSettings(),
        ];

        $this->apiRequest('POST', '/api/v1/backup/preview', $user['token'], $emptyBackup);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->decodeResponse()['blocked'] ?? null);

        // Restore vacío debe fallar con 409 y preservar la suscripción y el adjunto.
        $this->apiRequest('POST', '/api/v1/backup/restore', $user['token'], $emptyBackup, 1);
        self::assertResponseStatusCodeSame(409);

        $this->apiRequest('GET', '/api/v1/backup', $user['token']);
        self::assertResponseStatusCodeSame(200);
        $exported = $this->decodeResponse();
        self::assertCount(1, $exported['subscriptions'] ?? []);

        // Restore que conserva el servicio con adjunto sí funciona.
        $exported['subscriptions'][0]['name'] = 'RenamedKeep';
        $this->apiRequest('POST', '/api/v1/backup/restore', $user['token'], $exported, 1);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('GET', '/api/v1/subscriptions/'.$sub['id'], $user['token']);
        self::assertSame('RenamedKeep', $this->decodeResponse()['name'] ?? null);
    }
}
