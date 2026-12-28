<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PaymentMethodResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<PaymentMethodResource, void>
 */
final readonly class PaymentMethodDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);
        $id = strtolower((string) ($uriVariables['id'] ?? $data->id));

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'removeMethod',
            function (Connection $conn, int $newRevision) use ($user, $id, $request): void {
                $this->ledger->deletePaymentMethod($conn, $user->id, $id);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
        );
    }
}
