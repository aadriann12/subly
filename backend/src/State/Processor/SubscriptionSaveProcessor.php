<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\SubscriptionResource;
use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\ChangeTracker;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\PrivateTable;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<SubscriptionResource, SubscriptionResource>
 */
final readonly class SubscriptionSaveProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SubscriptionResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $raw = ResourceHydrator::fromSubscriptionResource($data);
        if (isset($uriVariables['id']) && \is_string($uriVariables['id'])) {
            $raw['id'] = strtolower($uriVariables['id']);
        }
        $validated = BackupValidator::validateSubscription($raw);

        $saved = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'save',
            function (Connection $conn, int $newRevision) use ($user, $validated, $request): array {
                $book = $this->ledger->readBook($conn, $user->id);
                $old = null;
                foreach ($book['subscriptions'] as $candidate) {
                    if (strtolower((string) ($candidate['id'] ?? '')) === $validated['id']) {
                        $old = $candidate;
                        break;
                    }
                }
                $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTIONS, $validated);
                $zone = (string) ($book['settings']['zone'] ?? 'Europe/Madrid');
                foreach (ChangeTracker::diff($old, $validated, $zone) as $event) {
                    $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTION_EVENTS, $event);
                }
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);

                return $validated;
            },
            'subs',
        );

        return ResourceHydrator::toSubscriptionResource($saved);
    }
}
