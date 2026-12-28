<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

final class ConnectionFactory
{
    public static function create(string $databaseUrl): Connection
    {
        if ($databaseUrl === '') {
            // Permite boot en dev/lint/openapi sin requerir credenciales ni base conectada.
            return DriverManager::getConnection([
                'driver' => 'pdo_pgsql',
                'host' => '127.0.0.1',
                'port' => 5432,
                'dbname' => 'postgres',
                'user' => 'postgres',
                'password' => '',
            ]);
        }

        $normalizedUrl = str_replace('@/', '@localhost/', $databaseUrl);
        $parts = parse_url($normalizedUrl);
        if (!\is_array($parts)) {
            throw new \InvalidArgumentException('DATABASE_URL tiene un formato inválido.');
        }

        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $params = [
            'driver' => 'pdo_pgsql',
            'dbname' => ltrim((string) ($parts['path'] ?? 'postgres'), '/') ?: 'postgres',
            'user' => isset($parts['user']) ? rawurldecode((string) $parts['user']) : 'postgres',
        ];
        if (isset($parts['pass'])) {
            $params['password'] = rawurldecode((string) $parts['pass']);
        }
        if (isset($query['host']) && \is_string($query['host']) && $query['host'] !== '') {
            // Soporta socket Unix aislado para pruebas: postgresql://postgres@/postgres?host=/tmp/subly&port=5490
            $params['host'] = $query['host'];
            $params['port'] = (int) ($query['port'] ?? 5432);
        } else {
            $params['host'] = (string) ($parts['host'] ?? '127.0.0.1');
            $params['port'] = (int) ($parts['port'] ?? 5432);
        }
        if (isset($query['sslmode']) && \is_string($query['sslmode']) && \in_array($query['sslmode'], ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            $params['sslmode'] = $query['sslmode'];
            $params['driverOptions'] = [\PDO::ATTR_TIMEOUT => 5];
        }

        return DriverManager::getConnection($params);
    }
}
