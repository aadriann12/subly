<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ScenarioCommand;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\ScenarioSimulator;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<ScenarioCommand, JsonResponse>
 */
final readonly class ScenarioSimulateProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private ExchangeRateService $exchangeRates,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fx = $this->exchangeRates->getRates();

        $result = $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $data, $fx): array {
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

            return ScenarioSimulator::simulate($book['subscriptions'], $edits, $day, $base, $rates, $rateDate);
        });

        return new JsonResponse($result, Response::HTTP_OK);
    }
}
