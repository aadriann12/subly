<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Exception\DomainForbiddenException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final class AdminRepository
{
    /**
     * Obtiene datos administrativos sin exponer suscripciones ni pagos privados de terceros.
     *
     * @return array{
     *     profiles: list<array<string, mixed>>,
     *     jobs: list<array<string, mixed>>,
     *     reports: list<array<string, mixed>>,
     *     audit_logs: list<array<string, mixed>>,
     *     stats: array<string, mixed>,
     *     signups: list<array<string, mixed>>
     * }
     */
    public function getOverview(Connection $conn, DatabaseTransactionManager $tx, string $uid): array
    {
        $isAdmin = (bool) $conn->fetchOne('SELECT sc.admin()');
        if (!$isAdmin) {
            throw new DomainForbiddenException('Se requiere rol de administrador.');
        }

        $profiles = $conn->fetchAllAssociative('SELECT id, name, email, created, seen, suspended, plan, revision FROM profiles ORDER BY created DESC LIMIT 500');
        $jobs = $conn->fetchAllAssociative('SELECT id, started, finished, errors FROM jobs ORDER BY started DESC LIMIT 500');
        $reports = $conn->fetchAllAssociative('SELECT id, uid, body, resolved FROM reports ORDER BY id DESC LIMIT 500');
        $auditLogs = $conn->fetchAllAssociative('SELECT id, actor, action, created FROM audit_logs ORDER BY id DESC LIMIT 500');

        // RESET ROLE acotado únicamente a agregados anónimos sin contenido financiero.
        $tx->resetRole();
        try {
            $statsRow = $conn->fetchAssociative(
                <<<'SQL'
                SELECT
                    COUNT(*)::int AS users,
                    COUNT(*) FILTER (WHERE seen > now() - interval '30 days')::int AS active,
                    (SELECT COUNT(*)::int FROM sc.subscriptions) AS services,
                    (SELECT COUNT(*)::int FROM sc.notification_deliveries WHERE attempts > 0 AND sent IS NULL) AS errors
                FROM sc.profiles
                SQL,
            );
            $signups = $conn->fetchAllAssociative(
                "SELECT to_char(created, 'YYYY-MM') AS month, COUNT(*)::int AS n FROM sc.profiles GROUP BY 1 ORDER BY 1",
            );
        } finally {
            $tx->scope($uid);
        }

        return [
            'profiles' => $profiles,
            'jobs' => $jobs,
            'reports' => $reports,
            'audit_logs' => $auditLogs,
            'stats' => $statsRow !== false ? $statsRow : ['users' => 0, 'active' => 0, 'services' => 0, 'errors' => 0],
            'signups' => $signups,
        ];
    }

    public function suspendUser(Connection $conn, string $targetUid, bool $suspended): void
    {
        $this->assertAdmin($conn);
        $updated = (int) $conn->executeStatement(
            'UPDATE profiles SET suspended = :suspended WHERE id = :id',
            ['suspended' => $suspended, 'id' => strtolower($targetUid)],
            ['suspended' => ParameterType::BOOLEAN],
        );
        if ($updated === 0) {
            throw new DomainForbiddenException('No puedes suspender tu propia cuenta o el usuario no existe.');
        }
    }

    public function resolveReport(Connection $conn, string $reportId): void
    {
        $this->assertAdmin($conn);
        $conn->executeStatement(
            'UPDATE reports SET resolved = true WHERE id = :id',
            ['id' => strtolower($reportId)],
        );
    }

    public function addCategory(Connection $conn, string $name): void
    {
        $this->assertAdmin($conn);
        $conn->executeStatement(
            'INSERT INTO defaults(name) VALUES (:name) ON CONFLICT DO NOTHING',
            ['name' => trim($name)],
        );
    }

    public function upsertProvider(Connection $conn, string $name, string $domain, string $category): void
    {
        $this->assertAdmin($conn);
        $conn->executeStatement(
            <<<'SQL'
            INSERT INTO providers(name, domain, category)
            VALUES (:name, :domain, :category)
            ON CONFLICT (name) DO UPDATE SET domain = excluded.domain, category = excluded.category
            SQL,
            ['name' => trim($name), 'domain' => strtolower(trim($domain)), 'category' => trim($category)],
        );
    }

    public function setFeatureFlag(Connection $conn, string $name, bool $enabled): void
    {
        $this->assertAdmin($conn);
        $conn->executeStatement(
            <<<'SQL'
            INSERT INTO feature_flags(name, enabled)
            VALUES (:name, :enabled)
            ON CONFLICT (name) DO UPDATE SET enabled = excluded.enabled
            SQL,
            ['name' => $name, 'enabled' => $enabled],
            ['enabled' => ParameterType::BOOLEAN],
        );
    }

    private function assertAdmin(Connection $conn): void
    {
        if (!(bool) $conn->fetchOne('SELECT sc.admin()')) {
            throw new DomainForbiddenException('Se requiere rol de administrador.');
        }
    }
}
