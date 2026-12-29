<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Infrastructure\Persistence\ConnectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectionFactoryTest extends TestCase
{
    public function testProdRequiresNonEmptyDatabaseUrl(): void
    {
        $this->expectException(\RuntimeException::class);
        ConnectionFactory::create('', 'prod');
    }

    public function testDevAllowsEmptyDatabaseUrl(): void
    {
        $connection = ConnectionFactory::create('', 'dev');
        self::assertSame('pdo_pgsql', $connection->getParams()['driver'] ?? null);
    }

    #[DataProvider('provideInsecureSslModes')]
    public function testProdRejectsInsecureOrInvalidSslModes(string $sslMode): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ConnectionFactory::create(
            'postgresql://app:secret@db.example.com:5432/postgres?sslmode='.$sslMode,
            'prod',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInsecureSslModes(): iterable
    {
        yield 'disable' => ['disable'];
        yield 'allow' => ['allow'];
        yield 'prefer' => ['prefer'];
        yield 'unknown' => ['invalid'];
    }

    #[DataProvider('provideSecureSslModes')]
    public function testProdAcceptsSecureSslModesWithTimeout(string $sslMode): void
    {
        $connection = ConnectionFactory::create(
            'postgresql://app:secret@db.example.com:5432/postgres?sslmode='.$sslMode,
            'prod',
        );
        $params = $connection->getParams();
        self::assertSame($sslMode, $params['sslmode'] ?? null);
        self::assertSame(5, $params['driverOptions'][\PDO::ATTR_TIMEOUT] ?? null);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSecureSslModes(): iterable
    {
        yield 'require' => ['require'];
        yield 'verify-ca' => ['verify-ca'];
        yield 'verify-full' => ['verify-full'];
    }

    public function testProdDefaultsMissingSslModeToVerifyFullWithTimeout(): void
    {
        $connection = ConnectionFactory::create(
            'postgresql://app:secret@db.example.com:5432/postgres',
            'prod',
        );
        $params = $connection->getParams();
        self::assertSame('verify-full', $params['sslmode'] ?? null);
        self::assertSame(5, $params['driverOptions'][\PDO::ATTR_TIMEOUT] ?? null);
    }
}
