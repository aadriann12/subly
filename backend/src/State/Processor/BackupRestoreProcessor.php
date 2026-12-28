<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BackupResource;
use App\Domain\Finance\BackupValidator;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<BackupResource, JsonResponse>
 */
final readonly class BackupRestoreProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $validated = BackupValidator::validate([
            'version' => $data->version,
            'subscriptions' => $data->subscriptions,
            'payments' => $data->payments,
            'subscription_events' => $data->subscription_events,
            'payment_methods' => $data->payment_methods,
            'budgets' => $data->budgets,
            'savings_recommendations' => $data->savings_recommendations,
            'settings' => $data->settings,
        ]);

        $newRevision = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'restore',
            function (Connection $conn, int $rev) use ($user, $validated): int {
                $this->ledger->restoreBook($conn, $user->id, $validated);

                return $rev;
            },
            'files',
        );

        RevisionHeaderHelper::recordNewRevision($request, $newRevision);

        return new JsonResponse([
            'restored' => true,
            'subscriptions' => \count($validated['subscriptions']),
            'revision' => $newRevision,
        ], Response::HTTP_OK);
    }
}
