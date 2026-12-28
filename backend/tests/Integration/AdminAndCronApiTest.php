<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\CivilDate;

final class AdminAndCronApiTest extends PostgresTestCase
{
    public function testAdminOverviewSuspendResolveAndFeatureFlags(): void
    {
        $admin = $this->createTestUser('Admin', isAdmin: true);
        $alice = $this->createTestUser('Alice');

        // Alice envía una incidencia.
        $this->apiRequest('POST', '/api/v1/reports', $alice['token'], ['body' => 'Error menor'], 0);
        self::assertResponseStatusCodeSame(201);

        $this->apiRequest('GET', '/api/v1/admin/overview', $admin['token']);
        self::assertResponseStatusCodeSame(200);
        $overview = $this->decodeResponse();
        self::assertGreaterThanOrEqual(2, $overview['stats']['users'] ?? 0);
        $reportId = (string) ($overview['reports'][0]['id'] ?? '');
        self::assertNotSame('', $reportId);

        // Admin no puede suspenderse a sí mismo (403).
        $this->apiRequest('PATCH', '/api/v1/admin/users/'.$admin['id'].'/suspend', $admin['token'], ['suspended' => true], 0);
        self::assertResponseStatusCodeSame(403);

        // Admin resuelve incidencia y deshabilita flag 'groups'.
        $this->apiRequest('PATCH', '/api/v1/admin/reports/'.$reportId.'/resolve', $admin['token'], [], 0);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('PUT', '/api/v1/admin/feature-flags/groups', $admin['token'], ['enabled' => false], 1);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('POST', '/api/v1/groups', $alice['token'], ['name' => 'Blocked'], 1);
        self::assertResponseStatusCodeSame(403);

        // Admin suspende a Alice -> Alice recibe 403 inmediatamente.
        $this->apiRequest('PATCH', '/api/v1/admin/users/'.$alice['id'].'/suspend', $admin['token'], ['suspended' => true], 2);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('GET', '/api/v1/workspace', $alice['token']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCronRejectsMissingOrWrongSecretAndDeduplicatesReminders(): void
    {
        $this->apiRequest('POST', '/api/v1/cron/reminders');
        self::assertResponseStatusCodeSame(403);

        $this->apiRequest('POST', '/api/v1/cron/reminders', 'wrong-secret');
        self::assertResponseStatusCodeSame(403);

        $alice = $this->createTestUser('Alice');
        $today = CivilDate::today('Europe/Madrid');
        $settings = array_merge(BackupValidator::defaultSettings(), ['email' => true, 'days' => '0']);
        $this->apiRequest('PUT', '/api/v1/settings', $alice['token'], $settings, 0);
        self::assertResponseStatusCodeSame(200);

        $sub = $this->sampleSubscription([
            'name' => 'Cobro Hoy',
            'start' => $today,
            'next' => $today,
            'period' => 'monthly',
            'days' => '0',
        ]);
        $this->apiRequest('POST', '/api/v1/subscriptions', $alice['token'], $sub, 1);
        self::assertResponseStatusCodeSame(201);

        $cronSecret = (string) ($_SERVER['CRON_SECRET'] ?? 'test-cron-secret-value');
        $this->apiRequest('POST', '/api/v1/cron/reminders', $cronSecret);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, $this->decodeResponse()['errors'] ?? null);
        self::assertCount(1, $this->emailSpy->sent);

        // Segunda ejecución el mismo día: deduplicado (0 correos extra).
        $this->apiRequest('POST', '/api/v1/cron/reminders', $cronSecret);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $this->emailSpy->sent);
    }
}
