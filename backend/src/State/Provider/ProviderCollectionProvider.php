<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProviderResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<ProviderResource>
 */
final readonly class ProviderCollectionProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    /** @return list<ProviderResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn): array {
            return array_map(static function (array $row): ProviderResource {
                $r = new ProviderResource();
                $r->name = (string) ($row['name'] ?? '');
                $r->domain = (string) ($row['domain'] ?? '');
                $r->category = (string) ($row['category'] ?? '');

                return $r;
            }, $this->ledger->listCatalogProviders($conn));
        });
    }
}
