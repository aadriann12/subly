<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BackupResource;
use App\Domain\Finance\BackupValidator;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<BackupResource, JsonResponse>
 */
final readonly class BackupPreviewProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $incoming = BackupValidator::validate([
            'version' => $data->version,
            'subscriptions' => $data->subscriptions,
            'payments' => $data->payments,
            'subscription_events' => $data->subscription_events,
            'payment_methods' => $data->payment_methods,
            'budgets' => $data->budgets,
            'savings_recommendations' => $data->savings_recommendations,
            'settings' => $data->settings,
        ]);

        $impact = $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $incoming): array {
            $current = $this->ledger->readBook($conn, $user->id);
            $attachments = $this->ledger->listAttachments($conn, $user->id);

            return BackupValidator::restoreImpact($current, $attachments, $incoming);
        });

        return new JsonResponse($impact, Response::HTTP_OK);
    }
}
