<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\SavingsDecisionResource;
use App\Domain\Finance\BackupValidator;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\PrivateTable;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<SavingsDecisionResource, SavingsDecisionResource>
 */
final readonly class SavingsDecisionProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SavingsDecisionResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $validated = BackupValidator::validateDecision([
            'id' => $data->id,
            'key' => $data->key,
            'until' => $data->until,
            'action' => $data->action,
        ]);

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'decision',
            function (Connection $conn, int $newRevision) use ($user, $validated, $request): void {
                $this->ledger->putItem($conn, $user->id, PrivateTable::SAVINGS_RECOMMENDATIONS, $validated);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
            'saving',
        );

        return ResourceHydrator::toSavingsDecisionResource($validated);
    }
}
