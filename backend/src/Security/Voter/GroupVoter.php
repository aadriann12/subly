<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, string>
 */
final class GroupVoter extends Voter
{
    public const MEMBER = 'SUBLY_GROUP_MEMBER';
    public const OWNER = 'SUBLY_GROUP_OWNER';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::MEMBER, self::OWNER], true) && \is_string($subject);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AuthenticatedUser || $user->suspended) {
            return false;
        }
        $gid = (string) $subject;
        if ($attribute === self::OWNER) {
            return (bool) $this->connection->fetchOne(
                'SELECT EXISTS (SELECT 1 FROM sc.groups WHERE id = :gid AND uid = :uid)',
                ['gid' => $gid, 'uid' => $user->id],
            );
        }

        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM sc.group_members WHERE gid = :gid AND uid = :uid)',
            ['gid' => $gid, 'uid' => $user->id],
        );
    }
}
