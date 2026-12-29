<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

final class ConnectionFactory
{
    public static function create(string $databaseUrl, string $environment = 'dev'): Connection
    {
        $isProd = $environment === 'prod';
        if ($databaseUrl === '') {
            if ($isProd) {
                throw new \RuntimeException('DATABASE_URL es obligatorio en producción.');
            }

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

        $sslMode = isset($query['sslmode']) && \is_string($query['sslmode'])
            ? strtolower(trim($query['sslmode']))
            : null;
        if ($isProd) {
            if ($sslMode === null || $sslMode === '') {
                $params['sslmode'] = 'verify-full';
                $params['driverOptions'] = [\PDO::ATTR_TIMEOUT => 5];
            } elseif (\in_array($sslMode, ['disable', 'allow', 'prefer'], true)) {
                throw new \InvalidArgumentException('sslmode debe ser require, verify-ca o verify-full en producción.');
            } elseif (\in_array($sslMode, ['require', 'verify-ca', 'verify-full'], true)) {
                $params['sslmode'] = $sslMode;
                $params['driverOptions'] = [\PDO::ATTR_TIMEOUT => 5];
            } else {
                throw new \InvalidArgumentException('sslmode tiene un valor inválido en producción.');
            }
        } elseif ($sslMode !== null && \in_array($sslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            $params['sslmode'] = $sslMode;
            $params['driverOptions'] = [\PDO::ATTR_TIMEOUT => 5];
        }

        return DriverManager::getConnection($params);
    }
}
