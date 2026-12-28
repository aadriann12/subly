<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class AdminVoter extends Voter
{
    public const MANAGE = 'SUBLY_ADMIN_MANAGE';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AuthenticatedUser || !$user->isAdmin || $user->suspended) {
            return false;
        }

        // Revalida rol y estado activo directamente en PostgreSQL.
        $ok = (bool) $this->connection->fetchOne(
            <<<'SQL'
            SELECT EXISTS (
                SELECT 1
                FROM sc.user_roles r
                JOIN sc.profiles p ON p.id = r.uid
                WHERE r.uid = :uid AND r.role = 'admin' AND NOT p.suspended
            )
            SQL,
            ['uid' => $user->id],
        );

        return $ok;
    }
}
