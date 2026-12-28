<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\InsightsResult;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\InsightsEngine;
use App\Domain\Finance\MoneyMath;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<InsightsResult>
 */
final readonly class InsightsProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private ExchangeRateService $exchangeRates,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): InsightsResult
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fx = $this->exchangeRates->getRates();

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $fx): InsightsResult {
            $book = $this->ledger->readBook($conn, $user->id);
            $settings = $book['settings'];
            $base = (string) ($settings['currency'] ?? 'EUR');
            $day = CivilDate::today((string) ($settings['zone'] ?? 'Europe/Madrid'));
            $rateDate = (string) ($settings['rateDate'] ?? '');
            /** @var array<string, string|null> $manual */
            $manual = \is_array($settings['manual'] ?? null) ? $settings['manual'] : ['EUR' => '1'];
            $rates = $rateDate !== '' ? $manual : $fx['rates'];

            $missing = false;
            foreach ($book['subscriptions'] as $s) {
                $cur = (string) ($s['currency'] ?? 'EUR');
                if ($cur !== $base && (empty($rates[$cur]) || empty($rates[$base]))) {
                    $missing = true;
                }
            }

            $out = new InsightsResult();
            $out->date = $day;
            $out->currency = $base;
            $out->missingRates = $missing;
            if ($missing) {
                return $out;
            }

            $tips = InsightsEngine::insights($book, $day, $rates);
            $potential = InsightsEngine::potentialSavings($book, $day, $tips);
            $out->potentialMonthly = MoneyMath::normalizeTwoDecimals($potential);
            $out->potentialAnnual = MoneyMath::normalizeTwoDecimals($potential->multipliedBy(12));
            $out->tips = array_map(static fn (array $tip): array => [
                'key' => $tip['key'],
                'code' => $tip['code'],
                'subId' => (string) ($tip['s']['id'] ?? ''),
                'subName' => (string) ($tip['s']['name'] ?? ''),
                'amountMonthly' => MoneyMath::normalizeTwoDecimals($tip['amount']),
                'data' => $tip['data'],
            ], $tips);

            return $out;
        });
    }
}
