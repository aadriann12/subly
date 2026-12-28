<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PaymentResource;
use App\Domain\Finance\PaymentLedger;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\PrivateTable;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<PaymentResource, PaymentResource>
 */
final readonly class PaymentCreateProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PaymentResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $input = [
            'id' => strtolower($data->id),
            'sub' => strtolower($data->sub),
            'kind' => $data->kind,
            'due' => $data->due,
            'date' => $data->date,
            'amount' => $data->amount,
            'currency' => $data->currency,
            'rates' => $data->rates,
            'rateDate' => $data->rateDate,
            'method' => $data->method,
            'provider' => $data->provider,
            'category' => $data->category,
        ];

        $saved = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'payment',
            function (Connection $conn, int $newRevision) use ($user, $input, $request): array {
                $book = $this->ledger->readBook($conn, $user->id);
                $recorded = PaymentLedger::recordPayment($book, $input);
                $this->ledger->putItem($conn, $user->id, PrivateTable::PAYMENTS, $recorded);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);

                return $recorded;
            },
        );

        return ResourceHydrator::toPaymentResource($saved);
    }
}
