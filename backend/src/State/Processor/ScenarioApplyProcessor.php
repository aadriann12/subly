<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ScenarioCommand;
use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainValidationException;
use App\Domain\Finance\ChangeTracker;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\ScenarioSimulator;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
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
 * @implements ProcessorInterface<ScenarioCommand, JsonResponse>
 */
final readonly class ScenarioApplyProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private ExchangeRateService $exchangeRates,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request, $data->revision);
        $fx = $this->exchangeRates->getRates();

        $payload = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'scenario.apply',
            function (Connection $conn, int $newRevision) use ($user, $data, $fx): array {
                $book = $this->ledger->readBook($conn, $user->id);
                $settings = $book['settings'];
                $zone = (string) ($settings['zone'] ?? 'Europe/Madrid');
                $day = CivilDate::today($zone);
                $base = (string) ($settings['currency'] ?? 'EUR');
                /** @var array<string, string|null> $rates */
                $rates = $data->rates ?? (\is_array($settings['manual'] ?? null) && (string) ($settings['rateDate'] ?? '') !== '' ? $settings['manual'] : $fx['rates']);
                $rateDate = $data->rateDate !== '' ? $data->rateDate : ((string) ($settings['rateDate'] ?? '') !== '' ? (string) $settings['rateDate'] : $fx['day']);

                /** @var list<array{original?: array<string, mixed>|null, draft: array<string, mixed>, source?: array<string, mixed>|null, error?: string|null}> $edits */
                $edits = $data->edits;
                $sim = ScenarioSimulator::simulate($book['subscriptions'], $edits, $day, $base, $rates, $rateDate);

                if ($sim['error'] === 'conflict') {
                    throw new DomainConflictException('Uno o más servicios cambiaron desde que se inició la simulación.');
                }
                if ($sim['error'] !== null) {
                    throw new DomainValidationException(sprintf('No se puede aplicar el escenario (%s).', $sim['error']));
                }

                $byId = [];
                foreach ($book['subscriptions'] as $existing) {
                    $byId[strtolower((string) ($existing['id'] ?? ''))] = $existing;
                }

                foreach ($sim['items'] as $sub) {
                    $old = $byId[$sub['id']] ?? null;
                    $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTIONS, $sub);
                    foreach (ChangeTracker::diff($old, $sub, $zone) as $event) {
                        $this->ledger->putItem($conn, $user->id, PrivateTable::SUBSCRIPTION_EVENTS, $event);
                    }
                }

                return [
                    'applied' => \count($sim['items']),
                    'revision' => $newRevision,
                    'before' => $sim['before'],
                    'after' => $sim['after'],
                    'diff' => $sim['diff'],
                ];
            },
            'subs',
        );

        RevisionHeaderHelper::recordNewRevision($request, (int) $payload['revision']);

        return new JsonResponse($payload, Response::HTTP_OK);
    }
}
