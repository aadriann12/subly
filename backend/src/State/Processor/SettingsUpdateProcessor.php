<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\SettingsResource;
use App\Domain\Finance\BackupValidator;
use App\Domain\Finance\CivilDate;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\PrivateTable;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProcessorInterface<SettingsResource, SettingsResource>
 */
final readonly class SettingsUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SettingsResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $validated = BackupValidator::validateSettings(ResourceHydrator::fromSettingsResource($data));
        $onboardingItems = [];
        if (\is_array($data->items)) {
            foreach ($data->items as $item) {
                $onboardingItems[] = BackupValidator::validateSubscription($item);
            }
        }

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'settings',
            function (Connection $conn, int $newRevision) use ($user, $validated, $onboardingItems, $request): void {
                $oldSettings = $this->ledger->readBook($conn, $user->id)['settings'];
                if ((string) ($oldSettings['budget'] ?? '0') !== (string) $validated['budget']) {
                    $this->ledger->putItem($conn, $user->id, PrivateTable::BUDGETS, [
                        'id' => strtolower(Uuid::v4()->toRfc4122()),
                        'date' => CivilDate::today((string) $validated['zone']),
                        'category' => '',
                        'amount' => $validated['budget'],
                    ]);
                }
                foreach ($onboardingItems as $sub) {
                    $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTIONS, $sub);
                }
                $this->ledger->putSettings($conn, $user->id, $validated);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
        );

        return ResourceHydrator::toSettingsResource($validated);
    }
}
