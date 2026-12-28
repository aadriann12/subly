<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BudgetResource;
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
 * @implements ProcessorInterface<BudgetResource, BudgetResource>
 */
final readonly class BudgetSaveProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BudgetResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $raw = [
            'id' => isset($uriVariables['id']) && \is_string($uriVariables['id']) ? strtolower($uriVariables['id']) : strtolower($data->id),
            'category' => $data->category,
            'amount' => $data->amount,
            'date' => $data->date,
        ];
        $validated = BackupValidator::validateBudget($raw);

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'budget',
            function (Connection $conn, int $newRevision) use ($user, $validated, $request): void {
                $this->ledger->putItem($conn, $user->id, PrivateTable::BUDGETS, $validated);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
        );

        return ResourceHydrator::toBudgetResource($validated);
    }
}
