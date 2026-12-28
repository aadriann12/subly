<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\CalendarEventsResult;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\RecurrenceScheduler;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<CalendarEventsResult>
 */
final readonly class CalendarEventsProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CalendarEventsResult
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $fromParam = $request?->query->getString('from', '') ?? '';
        $toParam = $request?->query->getString('to', '') ?? '';

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $fromParam, $toParam): CalendarEventsResult {
            $book = $this->ledger->readBook($conn, $user->id);
            $zone = (string) ($book['settings']['zone'] ?? 'Europe/Madrid');
            $defaultFrom = substr(CivilDate::today($zone), 0, 7).'-01';
            $from = $fromParam !== '' ? CivilDate::assertValid($fromParam) : $defaultFrom;
            $to = $toParam !== '' ? CivilDate::assertValid($toParam) : CivilDate::plusDays(CivilDate::addMonths($from, 1), -1);

            $out = new CalendarEventsResult();
            $out->from = $from;
            $out->to = $to;
            $out->events = array_map(
                static fn (array $e): array => [
                    'subId' => (string) ($e['sub']['id'] ?? ''),
                    'subName' => (string) ($e['sub']['name'] ?? ''),
                    'currency' => (string) ($e['sub']['currency'] ?? 'EUR'),
                    'date' => $e['date'],
                    'type' => $e['type'],
                    'value' => $e['value'],
                ],
                RecurrenceScheduler::events($book['subscriptions'], $book['payments'], $from, $to),
            );

            return $out;
        });
    }
}
