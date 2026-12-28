<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\BackupResource;
use App\Domain\Finance\BackupValidator;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<BackupResource>
 */
final readonly class BackupExportProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BackupResource
    {
        $user = ResourceHydrator::requireUser($this->security);

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): BackupResource {
            $book = $this->ledger->readBook($conn, $user->id);

            $out = new BackupResource();
            $out->version = BackupValidator::BACKUP_VERSION;
            $out->subscriptions = $book['subscriptions'];
            $out->payments = $book['payments'];
            $out->subscription_events = $book['subscription_events'];
            $out->payment_methods = $book['payment_methods'];
            $out->budgets = $book['budgets'];
            $out->savings_recommendations = $book['savings_recommendations'];
            $out->settings = $book['settings'];

            return $out;
        });
    }
}
