<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\GroupResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\GroupRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<GroupResource>
 */
final readonly class GroupOverviewProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private GroupRepository $groups,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): GroupResource
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn): GroupResource {
            $data = $this->groups->listForUser($conn);
            $out = new GroupResource();
            $out->groups = $data['groups'];
            $out->group_members = $data['group_members'];
            $out->shared_subscriptions = $data['shared_subscriptions'];
            $out->contributions = $data['contributions'];

            return $out;
        });
    }
}
