<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PaymentMethodResource;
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
 * @implements ProcessorInterface<PaymentMethodResource, PaymentMethodResource>
 */
final readonly class PaymentMethodSaveProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PaymentMethodResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $raw = [
            'id' => isset($uriVariables['id']) && \is_string($uriVariables['id']) ? strtolower($uriVariables['id']) : strtolower($data->id),
            'name' => $data->name,
            'type' => $data->type,
            'bank' => $data->bank,
            'last' => $data->last,
            'expiry' => $data->expiry,
            'color' => $data->color,
        ];
        $validated = BackupValidator::validateMethod($raw);

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'method',
            function (Connection $conn, int $newRevision) use ($user, $validated, $request): void {
                $this->ledger->putItem($conn, $user->id, PrivateTable::PAYMENT_METHODS, $validated);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
        );

        return ResourceHydrator::toPaymentMethodResource($validated);
    }
}
