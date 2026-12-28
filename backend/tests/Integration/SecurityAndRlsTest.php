<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class SecurityAndRlsTest extends PostgresTestCase
{
    public function testHealthAndDocsArePublicWhileWorkspaceRequiresGoogleAuth(): void
    {
        $this->apiRequest('GET', '/api/v1/health');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('ok', $this->decodeResponse()['status'] ?? null);

        $this->client->request('GET', '/api/docs.jsonopenapi');
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('GET', '/api/v1/workspace');
        self::assertResponseStatusCodeSame(401);

        $nonGoogle = $this->createTestUser(provider: 'email');
        $this->apiRequest('GET', '/api/v1/workspace', $nonGoogle['token']);
        self::assertResponseStatusCodeSame(401);

        $unconfirmed = $this->createTestUser(emailConfirmed: false);
        $this->apiRequest('GET', '/api/v1/workspace', $unconfirmed['token']);
        self::assertResponseStatusCodeSame(401);

        $suspended = $this->createTestUser(suspended: true);
        $this->apiRequest('GET', '/api/v1/workspace', $suspended['token']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testStrictRlsIsolationBetweenUsersAndAdminPrivacy(): void
    {
        $alice = $this->createTestUser('Alice');
        $bob = $this->createTestUser('Bob');
        $admin = $this->createTestUser('Admin', isAdmin: true);

        $sub = $this->sampleSubscription(['name' => 'Secreto Alice']);
        $this->apiRequest('POST', '/api/v1/subscriptions', $alice['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);

        // Bob no ve ni puede borrar la suscripción de Alice.
        $this->apiRequest('GET', '/api/v1/subscriptions', $bob['token']);
        self::assertSame([], $this->decodeResponse());

        $this->apiRequest('GET', '/api/v1/subscriptions/'.$sub['id'], $bob['token']);
        self::assertResponseStatusCodeSame(404);

        $this->apiRequest('DELETE', '/api/v1/subscriptions/'.$sub['id'], $bob['token'], revision: 0);
        self::assertResponseStatusCodeSame(404);

        // Admin no ve la suscripción privada de Alice y Bob no accede a /admin.
        $this->apiRequest('GET', '/api/v1/subscriptions', $admin['token']);
        self::assertSame([], $this->decodeResponse());

        $this->apiRequest('GET', '/api/v1/admin/overview', $bob['token']);
        self::assertResponseStatusCodeSame(403);

        // Cabeceras de seguridad presentes.
        $response = $this->client->getResponse();
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
    }

    public function testRejectsForeignOriginAndOversizedBody(): void
    {
        $alice = $this->createTestUser('Alice');
        $this->apiRequest('POST', '/api/v1/subscriptions', $alice['token'], $this->sampleSubscription(), 0, [
            'HTTP_ORIGIN' => 'https://evil.example',
        ]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/api/v1/reports', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'application/json',
        ], content: str_repeat('a', 4000001));
        self::assertResponseStatusCodeSame(413);
    }
}
