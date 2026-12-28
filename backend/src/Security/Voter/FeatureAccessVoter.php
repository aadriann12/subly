<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Domain\Access\AccessPolicy;
use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, string>
 */
final class FeatureAccessVoter extends Voter
{
    public const ACCESS = 'SUBLY_FEATURE_ACCESS';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ACCESS && \is_string($subject);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AuthenticatedUser || $user->suspended) {
            return false;
        }

        $planRows = $this->connection->fetchAllAssociative(
            'SELECT id, limits FROM sc.plans WHERE id = :plan',
            ['plan' => $user->plan],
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
            ['name' => (string) $subject],
        );
        $flags = [];
        foreach ($flagRows as $row) {
            $flags[] = ['name' => (string) $row['name'], 'enabled' => (bool) $row['enabled']];
        }

        return AccessPolicy::allowed($user->plan, $plans, $flags, (string) $subject);
    }
}
