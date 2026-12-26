<?php

namespace App\Service;

use PDO;

final class Database
{
    private ?PDO $pdo = null;

    private function connection(): PDO
    {
        if ($this->pdo) {
            return $this->pdo;
        }
        $url = parse_url(getenv('DATABASE_URL') ?: '');
        if (!isset($url['host'],$url['user'],$url['pass'],$url['path']) ||
            !in_array($url['scheme'], ['postgres','postgresql'], true) ||
            !preg_match('/^[a-zA-Z0-9.-]+$/D', $url['host']) ||
            !preg_match('~^/[a-zA-Z0-9_-]+$~D', $url['path'])) {
            throw new Problem(503);
        }
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;connect_timeout=5;sslmode=verify-full;sslrootcert=%s',
            $url['host'],
            $url['port'] ?? 5432,
            substr($url['path'], 1),
            getenv('PGSSLROOTCERT') ?: '/etc/ssl/certs/ca-certificates.crt'
        );
        $this->pdo = new PDO(
            $dsn,
            rawurldecode($url['user']),
            rawurldecode($url['pass']),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
        );
        return $this->pdo;
    }

    public function transaction(callable $fn, bool $snapshot = false): mixed
    {
        $db = $this->connection();
        $db->beginTransaction();
        try {
            if ($snapshot) {
                $db->exec('set transaction isolation level repeatable read, read only');
            }
            $db->exec("set local search_path=pg_catalog,sc; set local statement_timeout='15s'");
            $value = $fn();
            $db->commit();
            return $value;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function scope(string $uid): void
    {
        $this->one("select set_config('request.jwt.claim.sub',?,true)", [$uid]);
        $this->rows('set local role authenticated');
        if (!$this->one('select active() ok')['ok']) {
            throw new Problem(403);
        }
    }

    public function rows(string $sql, array $params = []): array
    {
        $stmt = $this->connection()->prepare($sql);
        foreach (array_values($params) as $i => $arg) {
            $stmt->bindValue($i + 1, $arg, match (true) {
                is_bool($arg) => PDO::PARAM_BOOL, is_int($arg) => PDO::PARAM_INT,
                is_null($arg) => PDO::PARAM_NULL, default => PDO::PARAM_STR
            });
        }
        $stmt->execute();
        return $stmt->columnCount() ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function one(string $sql, array $params = []): ?array
    {
        return $this->rows($sql, $params)[0] ?? null;
    }
}
