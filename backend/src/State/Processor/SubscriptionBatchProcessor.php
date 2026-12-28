<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\SubscriptionBatchCommand;
use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\ChangeTracker;
use App\Domain\Finance\CivilDate;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\PrivateTable;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<SubscriptionBatchCommand, JsonResponse>
 */
final readonly class SubscriptionBatchProcessor implements ProcessorInterface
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
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request, $data->revision);

        $validatedItems = array_map(
            static fn (array $item): array => BackupValidator::validateSubscription($item),
            $data->items,
        );

        $feature = $data->imported ? 'files' : 'subs';

        $newRevision = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'save',
            function (Connection $conn, int $rev) use ($user, $validatedItems, $data): int {
                $book = $this->ledger->readBook($conn, $user->id);
                $zone = (string) ($book['settings']['zone'] ?? 'Europe/Madrid');
                $byId = [];
                foreach ($book['subscriptions'] as $existing) {
                    $byId[strtolower((string) ($existing['id'] ?? ''))] = $existing;
                }

                foreach ($validatedItems as $sub) {
                    $old = $byId[$sub['id']] ?? null;
                    $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTIONS, $sub);
                    foreach (ChangeTracker::diff($old, $sub, $zone) as $event) {
                        $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTION_EVENTS, $event);
                    }
                    $byId[$sub['id']] = $sub;
                }

                if ($data->imported) {
                    $this->ledger->insertImportRecord($conn, $user->id, \count($validatedItems), CivilDate::today($zone));
                }

                return $rev;
            },
            $feature,
        );

        RevisionHeaderHelper::recordNewRevision($request, $newRevision);

        return new JsonResponse([
            'saved' => \count($validatedItems),
            'imported' => $data->imported,
            'revision' => $newRevision,
        ], Response::HTTP_OK);
    }
}
