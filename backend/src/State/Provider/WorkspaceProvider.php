<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\WorkspaceSnapshot;
use App\Domain\Exception\MissingExchangeRateException;
use App\Domain\Finance\CivilDate;
use App\Domain\Finance\InsightsEngine;
use App\Domain\Finance\MoneyMath;
use App\Domain\Finance\RecurrenceScheduler;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\GroupRepository;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Persistence\NotificationRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Brick\Math\BigDecimal;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<WorkspaceSnapshot>
 */
final readonly class WorkspaceProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private GroupRepository $groups,
        private NotificationRepository $notifications,
        private ExchangeRateService $exchangeRates,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): WorkspaceSnapshot
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fx = $this->exchangeRates->getRates();

        $snapshot = $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user, $fx): WorkspaceSnapshot {
            $book = $this->ledger->readBook($conn, $user->id);
            $groupData = $this->groups->listForUser($conn);
            $settings = $book['settings'];
            $base = (string) ($settings['currency'] ?? 'EUR');
            $zone = (string) ($settings['zone'] ?? 'Europe/Madrid');
            $today = CivilDate::today($zone);
            $monthStart = substr($today, 0, 7).'-01';
            $monthEnd = CivilDate::plusDays(CivilDate::addMonths($monthStart, 1), -1);
            $prevStart = CivilDate::addMonths($monthStart, -1);
            $prevEnd = CivilDate::plusDays($monthStart, -1);

            $rateDate = (string) ($settings['rateDate'] ?? '');
            /** @var array<string, string|null> $manual */
            $manual = \is_array($settings['manual'] ?? null) ? $settings['manual'] : ['EUR' => '1'];
            $rates = $rateDate !== '' ? $manual : $fx['rates'];

            $missing = false;
            $safe = static function (callable $fn) use (&$missing): BigDecimal {
                try {
                    return $fn();
                } catch (MissingExchangeRateException) {
                    $missing = true;

                    return BigDecimal::zero();
                }
            };

            $monthlyEq = MoneyMath::sum(array_map(
                static fn (array $s): BigDecimal => $safe(static fn (): BigDecimal => MoneyMath::equivalent($s, $today, $base, $rates)),
                $book['subscriptions'],
            ));
            $paidMonth = MoneyMath::sum(array_map(
                static fn (array $p): BigDecimal => $safe(static fn (): BigDecimal => MoneyMath::paidValue($p, $base)),
                array_values(array_filter(
                    $book['payments'],
                    static fn (array $p): bool => (string) ($p['date'] ?? '') >= $monthStart && (string) ($p['date'] ?? '') <= $today,
                )),
            ));
            $prevPaid = MoneyMath::sum(array_map(
                static fn (array $p): BigDecimal => $safe(static fn (): BigDecimal => MoneyMath::paidValue($p, $base)),
                array_values(array_filter(
                    $book['payments'],
                    static fn (array $p): bool => (string) ($p['date'] ?? '') >= $prevStart && (string) ($p['date'] ?? '') <= $prevEnd,
                )),
            ));
            $forecastEvents = array_values(array_filter(
                RecurrenceScheduler::events($book['subscriptions'], $book['payments'], $monthStart, $monthEnd),
                static fn (array $e): bool => $e['type'] === 'forecast',
            ));
            $pendingMonth = MoneyMath::sum(array_map(
                static fn (array $e): BigDecimal => $safe(
                    static fn (): BigDecimal => MoneyMath::convert($e['value'], (string) ($e['sub']['currency'] ?? 'EUR'), $base, $rates),
                ),
                $forecastEvents,
            ));

            foreach ($book['subscriptions'] as $s) {
                $cur = (string) ($s['currency'] ?? 'EUR');
                if ($cur !== $base && (empty($rates[$cur]) || empty($rates[$base]))) {
                    $missing = true;
                }
            }
            foreach ($book['payments'] as $p) {
                $cur = (string) ($p['currency'] ?? 'EUR');
                /** @var array<string, string|null> $pRates */
                $pRates = \is_array($p['rates'] ?? null) ? $p['rates'] : [];
                if ($cur !== $base && (empty($pRates[$cur]) || empty($pRates[$base]))) {
                    $missing = true;
                }
            }

            $tips = $missing ? [] : InsightsEngine::insights($book, $today, $rates);
            $potential = $missing ? BigDecimal::zero() : InsightsEngine::potentialSavings($book, $today, $tips);

            $out = new WorkspaceSnapshot();
            $out->uid = $user->id;
            $out->revision = $user->revision;
            $out->admin = $user->isAdmin;
            $out->plan = $user->plan;
            $out->settings = $settings;
            $out->subscriptions = $book['subscriptions'];
            $out->payments = $book['payments'];
            $out->subscription_events = $book['subscription_events'];
            $out->payment_methods = $book['payment_methods'];
            $out->budgets = $book['budgets'];
            $out->savings_recommendations = $book['savings_recommendations'];
            $out->groups = $groupData['groups'];
            $out->group_members = $groupData['group_members'];
            $out->shared_subscriptions = $groupData['shared_subscriptions'];
            $out->contributions = $groupData['contributions'];
            $out->providers = $this->ledger->listCatalogProviders($conn);
            $out->defaults = $this->ledger->listDefaults($conn);
            $out->feature_flags = $this->ledger->listFeatureFlags($conn);
            $out->notifications = $this->notifications->listForUser($conn, $user->id);
            $out->attachments = $this->ledger->listAttachments($conn, $user->id);
            $out->plans = $this->ledger->listPlans($conn);
            $out->metrics = [
                'date' => $today,
                'currency' => $base,
                'fxDay' => $rateDate !== '' ? $rateDate : $fx['day'],
                'missingRates' => $missing,
                'monthlyEquivalent' => MoneyMath::normalizeTwoDecimals($monthlyEq),
                'annualEquivalent' => MoneyMath::normalizeTwoDecimals($monthlyEq->multipliedBy(12)),
                'paidMonth' => MoneyMath::normalizeTwoDecimals($paidMonth),
                'prevPaidMonth' => MoneyMath::normalizeTwoDecimals($prevPaid),
                'pendingMonth' => MoneyMath::normalizeTwoDecimals($pendingMonth),
                'potentialSavingsMonthly' => MoneyMath::normalizeTwoDecimals($potential),
            ];

            return $out;
        });

        RevisionHeaderHelper::recordNewRevision($this->requestStack->getCurrentRequest(), $snapshot->revision);

        return $snapshot;
    }
}
