<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ExchangeRateResult;
use App\Infrastructure\ExchangeRate\ExchangeRateService;
use App\State\ResourceHydrator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<ExchangeRateResult>
 */
final readonly class ExchangeRateProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private ExchangeRateService $exchangeRates,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ExchangeRateResult
    {
        ResourceHydrator::requireUser($this->security);
        $date = $this->requestStack->getCurrentRequest()?->query->getString('date', '') ?? '';
        $data = $this->exchangeRates->getRates($date !== '' ? $date : null);

        $out = new ExchangeRateResult();
        $out->day = $data['day'];
        $out->rates = $data['rates'];

        return $out;
    }
}
