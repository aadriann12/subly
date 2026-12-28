<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Export\IcsCalendarExporter;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\RecurrenceScheduler;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class CalendarIcsController
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    #[Route('/api/v1/calendar/export.ics', name: 'subly_calendar_ics', methods: ['GET'], priority: 10)]
    public function export(Request $request): Response
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fromParam = $request->query->getString('from', '');
        $toParam = $request->query->getString('to', '');

        $ics = $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $fromParam, $toParam): string {
            $book = $this->ledger->readBook($conn, $user->id);
            $zone = (string) ($book['settings']['zone'] ?? 'Europe/Madrid');
            $defaultFrom = CivilDate::today($zone);
            $from = $fromParam !== '' ? CivilDate::assertValid($fromParam) : $defaultFrom;
            $to = $toParam !== '' ? CivilDate::assertValid($toParam) : CivilDate::addMonths($from, 12);

            $items = [];
            foreach (RecurrenceScheduler::events($book['subscriptions'], $book['payments'], $from, $to) as $event) {
                $items[] = [
                    'id' => (string) ($event['sub']['id'] ?? ''),
                    'name' => (string) ($event['sub']['name'] ?? ''),
                    'date' => $event['date'],
                ];
            }

            return IcsCalendarExporter::export($items);
        });

        return new Response($ics, Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="subly.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
