<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class GroupSharingApiTest extends PostgresTestCase
{
    public function testInvitationSingleUseHashedExactSplitContributionAndRevocation(): void
    {
        $alice = $this->createTestUser('Alice');
        $bob = $this->createTestUser('Bob');

        // Alice crea grupo.
        $this->apiRequest('POST', '/api/v1/groups', $alice['token'], ['name' => 'Piso'], 0);
        self::assertResponseStatusCodeSame(201);
        $gid = (string) ($this->decodeResponse()['id'] ?? '');
        self::assertNotSame('', $gid);

        // Genera invitación -> en BD solo se almacena SHA-256.
        $this->apiRequest('POST', '/api/v1/groups/'.$gid.'/invitations', $alice['token'], [], 1);
        self::assertResponseStatusCodeSame(201);
        $token = (string) ($this->decodeResponse()['token'] ?? '');
        self::assertSame(64, \strlen($token));

        $storedHash = (string) $this->connection->fetchOne('SELECT token FROM sc.group_invitations WHERE gid = :gid', ['gid' => $gid]);
        self::assertSame(hash('sha256', $token), $storedHash);
        self::assertNotSame($token, $storedHash);

        // Bob acepta (revisión inicial 0).
        $this->apiRequest('POST', '/api/v1/group-invitations/accept', $bob['token'], ['token' => $token], 0);
        self::assertResponseStatusCodeSame(200);

        // Reuso rechazado (409).
        $this->apiRequest('POST', '/api/v1/group-invitations/accept', $bob['token'], ['token' => $token], 1);
        self::assertResponseStatusCodeSame(409);

        // Bob no puede crear repartos (no es propietario -> 403).
        $this->apiRequest('POST', '/api/v1/groups/'.$gid.'/shared-subscriptions', $bob['token'], [
            'name' => 'Bad',
            'amount' => 501,
            'currency' => 'EUR',
        ], 1);
        self::assertResponseStatusCodeSame(403);

        // Alice crea reparto de 501 céntimos -> suma exacta 501.
        $this->apiRequest('POST', '/api/v1/groups/'.$gid.'/shared-subscriptions', $alice['token'], [
            'name' => 'Fibra',
            'amount' => 501,
            'currency' => 'EUR',
        ], 2);
        self::assertResponseStatusCodeSame(201);
        $shareId = (string) ($this->decodeResponse()['id'] ?? '');

        $this->apiRequest('GET', '/api/v1/groups', $bob['token']);
        $bobGroups = $this->decodeResponse();
        $shares = $bobGroups['shared_subscriptions'][0]['shares'] ?? [];
        self::assertSame(501, ($shares[$alice['id']] ?? 0) + ($shares[$bob['id']] ?? 0));

        // Alice registra aportación de Bob.
        $this->apiRequest('POST', '/api/v1/groups/'.$gid.'/contributions', $alice['token'], [
            'share' => $shareId,
            'member' => $bob['id'],
            'amount' => 250,
        ], 3);
        self::assertResponseStatusCodeSame(201);

        // Expulsar a Bob revoca visibilidad RLS sobre aportaciones.
        $this->apiRequest('DELETE', '/api/v1/groups/'.$gid.'/members/'.$bob['id'], $alice['token'], [], 4);
        self::assertResponseStatusCodeSame(200);

        $this->apiRequest('GET', '/api/v1/groups', $bob['token']);
        self::assertSame([], $this->decodeResponse()['contributions'] ?? []);
    }
}
