<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\AttachmentResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<AttachmentResource>
 */
final readonly class AttachmentCollectionProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    /** @return list<AttachmentResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): array {
            return array_map(static function (array $row): AttachmentResource {
                $r = new AttachmentResource();
                $r->id = $row['id'];
                $r->sub = $row['sub'];
                $r->data = $row['data'];

                return $r;
            }, $this->ledger->listAttachments($conn, $user->id));
        });
    }
}
