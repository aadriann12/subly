<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\SubscriptionResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<SubscriptionResource>
 */
final readonly class SubscriptionItemProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?SubscriptionResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $id = strtolower((string) ($uriVariables['id'] ?? ''));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            return null;
        }

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $id): ?SubscriptionResource {
            $row = $this->ledger->getSubscription($conn, $user->id, $id);

            return $row !== null ? ResourceHydrator::toSubscriptionResource($row) : null;
        });
    }
}
