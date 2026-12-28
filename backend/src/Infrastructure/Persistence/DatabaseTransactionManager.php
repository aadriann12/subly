<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Access\AccessPolicy;
use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainForbiddenException;
use Doctrine\DBAL\Connection;

/**
 * Coordina transacciones PostgreSQL con RLS (Row Level Security) sobre el esquema privado sc.
 *
 * REGLA CRÍTICA DE SEGURIDAD:
 * En sql/001.sql, el rol 'authenticated' no puede actualizar profiles.revision ni insertar
 * en audit_logs directamente. Por eso advanceRevision() y el registro de auditoría se ejecutan
 * ANTES de activar SET LOCAL ROLE authenticated. Toda lectura/escritura financiera de usuario
 * ocurre exclusivamente bajo 'authenticated' y RLS.
 */
final class DatabaseTransactionManager
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @template T
     * @param callable(Connection): T $fn
     * @return T
     */
    public function inReadOnlyUserTransaction(string $uid, callable $fn): mixed
    {
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $this->connection->executeStatement('SET LOCAL search_path = sc, public');
            $this->scope($uid);
            $result = $fn($this->connection);
            $this->connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->safeRollback();
            throw $e;
        }
    }

    /**
     * @template T
     * @param callable(Connection, int, string): T $fn
     * @return T
     */
    public function inUserWriteTransaction(
        string $uid,
        int $expectedRevision,
        string $auditAction,
        callable $fn,
        ?string $feature = null,
    ): mixed {
        return $this->runWriteTransaction($uid, $expectedRevision, $auditAction, true, $fn, $feature);
    }

    /**
     * Para comandos atómicos de grupos/reportes/administración que requieren privilegio acotado
     * antes de volver al ámbito RLS del usuario. Nunca leer finanzas privadas ajenas aquí.
     *
     * @template T
     * @param callable(Connection, int, string): T $fn
     * @return T
     */
    public function inPrivilegedWriteTransaction(
        string $uid,
        int $expectedRevision,
        string $auditAction,
        callable $fn,
        ?string $feature = null,
    ): mixed {
        return $this->runWriteTransaction($uid, $expectedRevision, $auditAction, false, $fn, $feature);
    }

    /**
     * Transacción privilegiada para tareas programadas (cron) sin contexto de usuario.
     *
     * @template T
     * @param callable(Connection): T $fn
     * @return T
     */
    public function inSystemTransaction(callable $fn): mixed
    {
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement('SET LOCAL search_path = sc, public');
            $result = $fn($this->connection);
            $this->connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->safeRollback();
            throw $e;
        }
    }

    public function scope(string $uid): void
    {
        $this->connection->executeStatement("SELECT set_config('request.jwt.claim.sub', :uid, true)", ['uid' => $uid]);
        $this->connection->executeStatement('SET LOCAL ROLE authenticated');
        $ok = (bool) $this->connection->fetchOne('SELECT sc.active()');
        if (!$ok) {
            throw new DomainForbiddenException('Cuenta suspendida o no autorizada.');
        }
    }

    public function resetRole(): void
    {
        $this->connection->executeStatement('RESET ROLE');
    }

    /**
     * @return array{revision: int, plan: string}
     */
    private function advanceRevision(string $uid, int $expectedRevision): array
    {
        $row = $this->connection->fetchAssociative(
            'UPDATE sc.profiles SET revision = revision + 1 WHERE id = :uid AND revision = :rev AND NOT suspended RETURNING revision, plan',
            ['uid' => $uid, 'rev' => $expectedRevision],
        );
        if ($row === false) {
            throw new DomainConflictException('Conflicto de concurrencia: recarga los datos antes de reintentar.');
        }

        return [
            'revision' => (int) $row['revision'],
            'plan' => (string) $row['plan'],
        ];
    }

    /**
     * @template T
     * @param callable(Connection, int, string): T $fn
     * @return T
     */
    private function runWriteTransaction(
        string $uid,
        int $expectedRevision,
        string $auditAction,
        bool $enableRlsScope,
        callable $fn,
        ?string $feature,
    ): mixed {
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement('SET LOCAL search_path = sc, public');
            $state = $this->advanceRevision($uid, $expectedRevision);

            $safeAction = mb_substr(trim($auditAction), 0, 50);
            $this->connection->executeStatement(
                'INSERT INTO sc.audit_logs(actor, action) VALUES (:actor, :action)',
                ['actor' => $uid, 'action' => $safeAction],
            );

            if ($feature !== null && $feature !== '') {
                $this->assertFeatureAllowed($state['plan'], $feature);
            }

            if ($enableRlsScope) {
                $this->scope($uid);
            }

            $result = $fn($this->connection, $state['revision'], $state['plan']);
            $this->connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->safeRollback();
            throw $e;
        }
    }

    private function assertFeatureAllowed(string $plan, string $feature): void
    {
        $planRows = $this->connection->fetchAllAssociative(
            'SELECT id, limits FROM sc.plans WHERE id = :plan',
            ['plan' => $plan],
        );
        $plans = [];
        foreach ($planRows as $row) {
            $limitsRaw = json_decode((string) $row['limits'], true);
            /** @var array<string, int> $limits */
            $limits = \is_array($limitsRaw) ? array_map('intval', $limitsRaw) : [];
            $plans[] = ['id' => (string) $row['id'], 'limits' => $limits];
        }

        $flagRows = $this->connection->fetchAllAssociative(
            'SELECT name, enabled FROM sc.feature_flags WHERE name = :name',
            ['name' => $feature],
        );
        $flags = [];
        foreach ($flagRows as $row) {
            $flags[] = ['name' => (string) $row['name'], 'enabled' => (bool) $row['enabled']];
        }

        if (!AccessPolicy::allowed($plan, $plans, $flags, $feature)) {
            throw new DomainForbiddenException('Esta funcionalidad no está habilitada para tu cuenta.');
        }
    }

    private function safeRollback(): void
    {
        if ($this->connection->isTransactionActive()) {
            try {
                $this->connection->rollBack();
            } catch (\Throwable) {
                // La conexión ya puede haber abortado.
            }
        }
    }
}
