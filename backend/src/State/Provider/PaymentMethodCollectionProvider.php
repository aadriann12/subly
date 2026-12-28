<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\PaymentMethodResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<PaymentMethodResource>
 */
final readonly class PaymentMethodCollectionProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    /** @return list<PaymentMethodResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): array {
            return array_map(ResourceHydrator::toPaymentMethodResource(...), $this->ledger->readBook($conn, $user->id)['payment_methods']);
        });
    }
}
