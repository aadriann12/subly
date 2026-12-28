<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainForbiddenException;
use App\Domain\Finance\MoneyMath;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final class GroupRepository
{
    /**
     * Lee grupos, miembros, repartos y aportaciones visibles bajo RLS 'authenticated'.
     *
     * @return array{
     *     groups: list<array<string, mixed>>,
     *     group_members: list<array<string, mixed>>,
     *     shared_subscriptions: list<array<string, mixed>>,
     *     contributions: list<array<string, mixed>>
     * }
     */
    public function listForUser(Connection $conn): array
    {
        $shared = $conn->fetchAllAssociative('SELECT id, gid, name, amount, currency, shares FROM shared_subscriptions');
        foreach ($shared as &$row) {
            $shares = json_decode((string) $row['shares'], true);
            $row['amount'] = (string) $row['amount'];
            $row['shares'] = \is_array($shares) ? $shares : [];
        }
        unset($row);

        $contributions = $conn->fetchAllAssociative('SELECT id, gid, share, uid, amount, created FROM contributions');
        foreach ($contributions as &$c) {
            $c['amount'] = (string) $c['amount'];
        }
        unset($c);

        return [
            'groups' => $conn->fetchAllAssociative('SELECT id, uid, name FROM groups'),
            'group_members' => $conn->fetchAllAssociative('SELECT gid, uid, name FROM group_members'),
            'shared_subscriptions' => $shared,
            'contributions' => $contributions,
        ];
    }

    public function create(Connection $conn, string $uid, string $name): string
    {
        $gid = strtolower(Uuid::v4()->toRfc4122());
        $conn->executeStatement(
            'INSERT INTO sc.groups(id, uid, name) VALUES (:id, :uid, :name)',
            ['id' => $gid, 'uid' => $uid, 'name' => trim($name)],
        );
        $conn->executeStatement(
            'INSERT INTO sc.group_members(gid, uid, name) SELECT :gid, id, name FROM sc.profiles WHERE id = :uid ON CONFLICT DO NOTHING',
            ['gid' => $gid, 'uid' => $uid],
        );

        return $gid;
    }

    public function createInvitation(Connection $conn, string $uid, string $gid): string
    {
        $this->assertOwnerMember($conn, $uid, $gid);
        $token = bin2hex(random_bytes(32)); // 64 hex chars
        $hash = hash('sha256', $token);
        $conn->executeStatement(
            'INSERT INTO sc.group_invitations(token, gid) VALUES (:hash, :gid)',
            ['hash' => $hash, 'gid' => strtolower($gid)],
        );

        return $token;
    }

    public function acceptInvitation(Connection $conn, string $uid, string $token): string
    {
        $hash = hash('sha256', $token);
        $gid = $conn->fetchOne(
            'DELETE FROM sc.group_invitations WHERE token = :hash AND expires > now() RETURNING gid',
            ['hash' => $hash],
        );
        if (!\is_string($gid)) {
            throw new DomainConflictException('Invitación no válida, ya utilizada o caducada.');
        }

        $owner = $conn->fetchOne('SELECT uid FROM sc.groups WHERE id = :gid FOR UPDATE', ['gid' => $gid]);
        if (!\is_string($owner)) {
            throw new DomainForbiddenException('Grupo no disponible.');
        }

        $conn->executeStatement(
            'INSERT INTO sc.group_members(gid, uid, name) SELECT :gid, id, name FROM sc.profiles WHERE id = :uid ON CONFLICT DO NOTHING',
            ['gid' => $gid, 'uid' => $uid],
        );

        return strtolower($gid);
    }

    public function rejectInvitation(Connection $conn, string $token): void
    {
        $hash = hash('sha256', $token);
        $gid = $conn->fetchOne(
            'DELETE FROM sc.group_invitations WHERE token = :hash AND expires > now() RETURNING gid',
            ['hash' => $hash],
        );
        if (!\is_string($gid)) {
            throw new DomainConflictException('Invitación no válida, ya utilizada o caducada.');
        }
    }

    public function removeMember(Connection $conn, string $actorUid, string $gid, string $memberUid): void
    {
        $gid = strtolower($gid);
        $memberUid = strtolower($memberUid);
        $owner = $this->lockOwner($conn, $gid);
        $members = $this->listMemberIds($conn, $gid);

        if (!\in_array($actorUid, $members, true) || ($owner !== $actorUid && $memberUid !== $actorUid)) {
            throw new DomainForbiddenException('No tienes permiso para retirar a este miembro.');
        }
        if ($memberUid === $owner) {
            throw new DomainConflictException('El propietario no puede abandonar el grupo sin eliminarlo.');
        }

        $conn->executeStatement(
            'DELETE FROM sc.group_members WHERE gid = :gid AND uid = :uid',
            ['gid' => $gid, 'uid' => $memberUid],
        );
    }

    public function deleteGroup(Connection $conn, string $actorUid, string $gid): void
    {
        $gid = strtolower($gid);
        $this->assertOwnerMember($conn, $actorUid, $gid);
        $conn->executeStatement('DELETE FROM sc.groups WHERE id = :gid', ['gid' => $gid]);
    }

    /**
     * @param array<string, int>|null $customShares
     */
    public function shareSubscription(
        Connection $conn,
        string $actorUid,
        string $gid,
        string $name,
        int $amountCents,
        string $currency,
        ?array $customShares,
    ): string {
        $gid = strtolower($gid);
        $this->assertOwnerMember($conn, $actorUid, $gid);
        $members = $this->listMemberIds($conn, $gid);

        if ($customShares === null) {
            $shares = MoneyMath::splitCents($amountCents, $members);
        } else {
            $shares = [];
            $sum = 0;
            foreach ($customShares as $memberId => $cents) {
                $normalizedId = strtolower((string) $memberId);
                if (!\in_array($normalizedId, $members, true) || $cents <= 0) {
                    throw new DomainConflictException('Los repartos deben corresponder a miembros activos con importes positivos.');
                }
                $shares[$normalizedId] = $cents;
                $sum += $cents;
            }
            if ($sum !== $amountCents) {
                throw new DomainConflictException('La suma de participaciones debe coincidir exactamente con el total.');
            }
        }

        $shareId = strtolower(Uuid::v4()->toRfc4122());
        $conn->executeStatement(
            'INSERT INTO sc.shared_subscriptions(id, gid, name, amount, currency, shares) VALUES (:id, :gid, :name, :amount, :currency, :shares)',
            [
                'id' => $shareId,
                'gid' => $gid,
                'name' => trim($name),
                'amount' => $amountCents,
                'currency' => $currency,
                'shares' => json_encode($shares, JSON_THROW_ON_ERROR),
            ],
        );

        return $shareId;
    }

    public function recordContribution(
        Connection $conn,
        string $actorUid,
        string $gid,
        string $shareId,
        string $memberUid,
        int $amountCents,
    ): string {
        $gid = strtolower($gid);
        $shareId = strtolower($shareId);
        $memberUid = strtolower($memberUid);
        $this->assertOwnerMember($conn, $actorUid, $gid);
        $members = $this->listMemberIds($conn, $gid);
        if (!\in_array($memberUid, $members, true)) {
            throw new DomainForbiddenException('El miembro no pertenece a este grupo.');
        }

        $contributionId = strtolower(Uuid::v4()->toRfc4122());
        $conn->executeStatement(
            'INSERT INTO sc.contributions(id, gid, share, uid, amount) VALUES (:id, :gid, :share, :uid, :amount)',
            [
                'id' => $contributionId,
                'gid' => $gid,
                'share' => $shareId,
                'uid' => $memberUid,
                'amount' => $amountCents,
            ],
        );

        return $contributionId;
    }

    public function notifyMember(Connection $conn, string $actorUid, string $gid, string $memberUid): void
    {
        $gid = strtolower($gid);
        $memberUid = strtolower($memberUid);
        $this->assertOwnerMember($conn, $actorUid, $gid);
        $members = $this->listMemberIds($conn, $gid);
        if (!\in_array($memberUid, $members, true)) {
            throw new DomainForbiddenException('El miembro no pertenece a este grupo.');
        }

        $conn->executeStatement(
            "INSERT INTO sc.notifications(uid, id, data) VALUES (:uid, gen_random_uuid(), jsonb_build_object('body', 'Revisa tus aportaciones / Check your contributions', 'date', current_date::text))",
            ['uid' => $memberUid],
        );
    }

    private function lockOwner(Connection $conn, string $gid): string
    {
        $owner = $conn->fetchOne('SELECT uid FROM sc.groups WHERE id = :gid FOR UPDATE', ['gid' => strtolower($gid)]);
        if (!\is_string($owner)) {
            throw new DomainForbiddenException('Grupo no encontrado o sin acceso.');
        }

        return strtolower($owner);
    }

    /** @return list<string> */
    private function listMemberIds(Connection $conn, string $gid): array
    {
        $rows = $conn->fetchFirstColumn('SELECT uid FROM sc.group_members WHERE gid = :gid', ['gid' => strtolower($gid)]);

        return array_map(static fn (mixed $v): string => strtolower((string) $v), $rows);
    }

    private function assertOwnerMember(Connection $conn, string $actorUid, string $gid): void
    {
        $owner = $this->lockOwner($conn, $gid);
        $members = $this->listMemberIds($conn, $gid);
        if (!\in_array($actorUid, $members, true) || $owner !== $actorUid) {
            throw new DomainForbiddenException('Solo el propietario del grupo puede realizar esta acción.');
        }
    }
}
