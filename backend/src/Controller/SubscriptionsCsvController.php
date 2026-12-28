<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Export\SafeCsvExporter;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class SubscriptionsCsvController
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
    ) {
    }

    #[Route('/api/v1/subscriptions/export.csv', name: 'subly_subscriptions_csv', methods: ['GET'], priority: 10)]
    public function export(): Response
    {
        $user = ResourceHydrator::requireUser($this->security);

        $csv = $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): string {
            $book = $this->ledger->readBook($conn, $user->id);
            $rows = [];
            foreach ($book['subscriptions'] as $s) {
                $rows[] = [
                    'id' => (string) ($s['id'] ?? ''),
                    'name' => (string) ($s['name'] ?? ''),
                    'price' => (string) ($s['price'] ?? '0'),
                    'currency' => (string) ($s['currency'] ?? 'EUR'),
                    'period' => (string) ($s['period'] ?? 'monthly'),
                    'state' => (string) ($s['state'] ?? 'active'),
                    'start' => (string) ($s['start'] ?? ''),
                    'next' => (string) ($s['next'] ?? ''),
                    'category' => (string) ($s['category'] ?? ''),
                    'provider' => (string) ($s['provider'] ?? ''),
                ];
            }

            if ($rows === []) {
                return "id,name,price,currency,period,state,start,next,category,provider\n";
            }

            return SafeCsvExporter::export($rows);
        });

        return new Response($csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="subly-subscriptions.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
