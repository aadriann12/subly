<?php

declare(strict_types=1);

namespace App\Infrastructure\ExchangeRate;

use App\Domain\Finance\CivilDate;
use Doctrine\DBAL\Connection;

final readonly class ExchangeRateService
{
    public function __construct(
        private Connection $connection,
        private EcbRatesClientInterface $client,
    ) {
    }

    /**
     * Devuelve la tasa de referencia más reciente dentro de los 7 días anteriores a $target.
     * Nunca asume paridad entre monedas si no hay cotización válida.
     *
     * @return array{day: string, rates: array<string, string>}
     */
    public function getRates(?string $targetDate = null, ?\DateTimeImmutable $now = null): array
    {
        $today = CivilDate::today('UTC', $now);
        $target = $targetDate !== null && $targetDate !== '' ? CivilDate::assertValid($targetDate) : $today;
        $minDay = CivilDate::plusDays($target, -7);

        $row = $this->connection->fetchAssociative(
            'SELECT day::text AS day, rates FROM sc.exchange_rates WHERE day <= :target AND day >= :minDay ORDER BY day DESC LIMIT 1',
            ['target' => $target, 'minDay' => $minDay],
        );
        /** @var array{day: string, rates: array<string, string>}|null $cached */
        $cached = null;
        if ($row !== false) {
            $decoded = json_decode((string) $row['rates'], true);
            if (\is_array($decoded)) {
                $cached = [
                    'day' => (string) $row['day'],
                    'rates' => array_map('strval', $decoded),
                ];
            }
        }

        if ($cached !== null && $cached['day'] === $target) {
            return $cached;
        }

        try {
            $xml = $this->client->fetchXml($target < $today);
            if ($xml !== null) {
                $parsed = EcbXmlParser::parse($xml);
                foreach ($parsed as $entry) {
                    if ($entry['day'] <= $target && $entry['day'] >= $minDay) {
                        $this->connection->executeStatement(
                            'INSERT INTO sc.exchange_rates(day, rates) VALUES (:day, :rates) ON CONFLICT DO NOTHING',
                            ['day' => $entry['day'], 'rates' => json_encode($entry['rates'], JSON_THROW_ON_ERROR)],
                        );

                        return $entry;
                    }
                }
            }
        } catch (\Throwable) {
            // Si el BCE falla, cae a caché fechada o solo EUR (sin asumir paridad).
        }

        return $cached ?? ['day' => '', 'rates' => ['EUR' => '1']];
    }
}
