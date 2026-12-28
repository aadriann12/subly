<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Infrastructure\Auth\SupabaseUserIdentity;
use App\Tests\Double\DatabaseSupabaseAuthAdmin;
use App\Tests\Double\FakeEcbRatesClient;
use App\Tests\Double\InMemoryStorageClient;
use App\Tests\Double\InMemorySupabaseTokenVerifier;
use App\Tests\Double\SpyEmailSender;
use App\Tests\Double\SpyPushSender;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

abstract class PostgresTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected Connection $connection;
    protected InMemorySupabaseTokenVerifier $verifier;
    protected InMemoryStorageClient $storage;
    protected FakeEcbRatesClient $ecb;
    protected SpyEmailSender $emailSpy;
    protected SpyPushSender $pushSpy;
    protected DatabaseSupabaseAuthAdmin $authAdmin;
    /** @var list<string> */
    protected array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();

        $container = static::getContainer();
        /** @var Connection $conn */
        $conn = $container->get(Connection::class);
        $this->connection = $conn;
        /** @var InMemorySupabaseTokenVerifier $verifier */
        $verifier = $container->get(InMemorySupabaseTokenVerifier::class);
        $this->verifier = $verifier;
        $this->verifier->reset();
        /** @var InMemoryStorageClient $storage */
        $storage = $container->get(InMemoryStorageClient::class);
        $this->storage = $storage;
        $this->storage->reset();
        /** @var FakeEcbRatesClient $ecb */
        $ecb = $container->get(FakeEcbRatesClient::class);
        $this->ecb = $ecb;
        $this->ecb->xml = null;
        /** @var SpyEmailSender $emailSpy */
        $emailSpy = $container->get(SpyEmailSender::class);
        $this->emailSpy = $emailSpy;
        $this->emailSpy->reset();
        /** @var SpyPushSender $pushSpy */
        $pushSpy = $container->get(SpyPushSender::class);
        $this->pushSpy = $pushSpy;
        $this->pushSpy->reset();
        /** @var DatabaseSupabaseAuthAdmin $authAdmin */
        $authAdmin = $container->get(DatabaseSupabaseAuthAdmin::class);
        $this->authAdmin = $authAdmin;
        $this->authAdmin->reset();

        $this->createdUserIds = [];
        $this->connection->executeStatement('DELETE FROM sc.storage_cleanup');
        $this->connection->executeStatement('DELETE FROM sc.feature_flags');
        $this->connection->executeStatement('DELETE FROM sc.defaults');
        $this->connection->executeStatement('DELETE FROM sc.exchange_rates');
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->executeStatement('RESET ROLE');
            foreach ($this->createdUserIds as $uid) {
                $this->connection->executeStatement('DELETE FROM auth.users WHERE id = :id', ['id' => $uid]);
            }
            $this->connection->executeStatement('DELETE FROM sc.storage_cleanup');
            $this->connection->executeStatement('DELETE FROM sc.feature_flags');
            $this->connection->executeStatement('DELETE FROM sc.defaults');
            $this->connection->executeStatement('DELETE FROM sc.jobs');
            $this->connection->executeStatement('DELETE FROM sc.exchange_rates');
        }
        parent::tearDown();
    }

    /**
     * Crea un usuario sintético en auth.users y registra su token en el verificador en memoria.
     *
     * @return array{id: string, token: string, email: string}
     */
    protected function createTestUser(
        string $name = 'Usuario Prueba',
        bool $isAdmin = false,
        string $provider = 'google',
        bool $emailConfirmed = true,
        bool $suspended = false,
    ): array {
        $uid = strtolower(Uuid::v4()->toRfc4122());
        $token = 'tok-'.bin2hex(random_bytes(16));
        $email = sprintf('user-%s@subly.invalid', substr($uid, 0, 8));

        $this->connection->executeStatement(
            'INSERT INTO auth.users(id, raw_app_meta_data, raw_user_meta_data, email) VALUES (:id, :appMeta, :userMeta, :email)',
            [
                'id' => $uid,
                'appMeta' => json_encode(['provider' => $provider], JSON_THROW_ON_ERROR),
                'userMeta' => json_encode(['full_name' => $name], JSON_THROW_ON_ERROR),
                'email' => $email,
            ],
        );
        $this->createdUserIds[] = $uid;

        if ($isAdmin) {
            $this->connection->executeStatement(
                "INSERT INTO sc.user_roles(uid, role) VALUES (:uid, 'admin') ON CONFLICT DO NOTHING",
                ['uid' => $uid],
            );
        }
        if ($suspended) {
            $this->connection->executeStatement(
                'UPDATE sc.profiles SET suspended = true WHERE id = :uid',
                ['uid' => $uid],
            );
        }

        $this->verifier->register($token, new SupabaseUserIdentity(
            id: $uid,
            email: $email,
            name: $name,
            provider: $provider,
            emailConfirmed: $emailConfirmed,
        ));

        return ['id' => $uid, 'token' => $token, 'email' => $email];
    }

    protected function getRevision(string $token): int
    {
        $this->client->request('GET', '/api/v1/workspace', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $data = $this->decodeResponse();

        return (int) ($data['revision'] ?? 0);
    }

    /**
     * @param array<string, mixed>|null $json
     * @param array<string, string> $headers
     */
    protected function apiRequest(
        string $method,
        string $uri,
        ?string $token = null,
        ?array $json = null,
        ?int $revision = null,
        array $headers = [],
    ): void {
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        if ($revision !== null) {
            $server['HTTP_X_SUBLY_REVISION'] = (string) $revision;
        }
        foreach ($headers as $k => $v) {
            $server[$k] = $v;
        }

        $body = $json !== null ? json_encode($json, JSON_THROW_ON_ERROR) : null;
        $this->client->request($method, $uri, server: $server, content: $body);
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeResponse(): array
    {
        $content = (string) $this->client->getResponse()->getContent();
        if ($content === '') {
            return [];
        }
        $decoded = json_decode($content, true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function sampleSubscription(array $overrides = []): array
    {
        return array_merge([
            'id' => strtolower(Uuid::v4()->toRfc4122()),
            'name' => 'Hosting Anual',
            'price' => '120',
            'currency' => 'EUR',
            'period' => 'year',
            'state' => 'active',
            'start' => '2025-01-31',
            'next' => '2025-01-31',
            'end' => '',
            'deadline' => '',
            'trial' => '',
            'category' => 'Nube',
            'provider' => 'Cloud',
            'tax' => '0',
            'discount' => '0',
            'until' => '',
            'interval' => 1,
            'auto' => true,
            'archived' => false,
            'method' => 'Visa',
            'account' => '',
            'plan' => 'Standard',
            'notes' => '',
            'description' => '',
            'tags' => '',
            'people' => '',
            'usage' => 'unknown',
            'rating' => 0,
            'url' => '',
            'days' => '',
            'annual' => '',
            'shareable' => false,
            'individual' => '',
        ], $overrides);
    }
}
