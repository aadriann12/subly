<?php

declare(strict_types=1);

namespace App\Infrastructure\ExchangeRate;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class HttpEcbRatesClient implements EcbRatesClientInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function fetchXml(bool $historical90Days): ?string
    {
        $source = $historical90Days ? 'hist-90d' : 'daily';
        $url = sprintf('https://www.ecb.europa.eu/stats/eurofxref/eurofxref-%s.xml', $source);

        try {
            $response = $this->httpClient->request('GET', $url, ['timeout' => 5.0]);
            if ($response->getStatusCode() !== 200) {
                return null;
            }

            return $response->getContent(false);
        } catch (\Throwable) {
            return null;
        }
    }
}
