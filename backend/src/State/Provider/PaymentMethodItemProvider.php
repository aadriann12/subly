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
final readonly class PaymentMethodItemProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?PaymentMethodResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $id = strtolower((string) ($uriVariables['id'] ?? ''));

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $id): ?PaymentMethodResource {
            foreach ($this->ledger->readBook($conn, $user->id)['payment_methods'] as $method) {
                if (strtolower((string) ($method['id'] ?? '')) === $id) {
                    return ResourceHydrator::toPaymentMethodResource($method);
                }
            }

            return null;
        });
    }
}
