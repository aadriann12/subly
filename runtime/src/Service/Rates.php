<?php

namespace App\Service;

use App\Infrastructure\ExchangeRate\EcbXmlParser;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Rates
{
    public function __construct(private Database $db, private HttpClientInterface $http)
    {
    }

    public function get(?string $date = null): array
    {
        $now = gmdate('Y-m-d');
        $date ??= $now;
        if (!preg_match('/^\d{4}-\d\d-\d\d$/D', $date) || $date < '1900-01-01' ||
            \DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') !== $date) {
            throw new Problem(400);
        }
        $min = (new \DateTimeImmutable($date))->modify('-7 days')->format('Y-m-d');
        $cached = $this->db->one('select day::text,rates from sc.exchange_rates where day between ? and ? order by day desc limit 1', [$min,$date]);
        if ($cached) {
            $cached['rates'] = json_decode($cached['rates'], true, 16, JSON_THROW_ON_ERROR);
        }
        if (($cached['day'] ?? null) === $date) {
            return $cached;
        }
        try {
            $source = $date < $now ? 'hist-90d' : 'daily';
            $xml = $this->http->request(
                'GET',
                "https://www.ecb.europa.eu/stats/eurofxref/eurofxref-$source.xml",
                ['max_duration' => 5,'max_redirects' => 0]
            )->getContent();
            if (strlen($xml) > 1048576) {
                throw new Problem(503);
            }
            $rows = EcbXmlParser::parse($xml);
            usort($rows, static fn ($a, $b) => $b['day'] <=> $a['day']);
            foreach ($rows as $row) {
                if ($row['day'] <= $date && $row['day'] >= $min) {
                    $this->db->rows('insert into sc.exchange_rates values(?,?) on conflict do nothing', [$row['day'],json_encode($row['rates'])]);
                    return $row;
                }
            }
        } catch (\Throwable) { /* Only return dated cache entries. */
        }
        return $cached ?: ['day' => '','rates' => ['EUR' => '1']];
    }
}
