<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\NotificationResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\NotificationRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<NotificationResource>
 */
final readonly class NotificationCollectionProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private NotificationRepository $notifications,
    ) {
    }

    /** @return list<NotificationResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): array {
            return array_map(static function (array $row): NotificationResource {
                $r = new NotificationResource();
                $r->id = $row['id'];
                $r->data = $row['data'];

                return $r;
            }, $this->notifications->listForUser($conn, $user->id));
        });
    }
}
