<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\SettingsUpdateProcessor;
use App\State\Provider\SettingsProvider;
use App\Validator as SublyAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[ApiResource(
    shortName: 'Settings',
    operations: [
        new Get(
            uriTemplate: '/v1/settings',
            uriVariables: [],
            openapi: new Operation(tags: ['Ajustes'], summary: 'Lee preferencias del espacio del usuario'),
            provider: SettingsProvider::class,
        ),
        new Put(
            uriTemplate: '/v1/settings',
            uriVariables: [],
            read: false,
            openapi: new Operation(tags: ['Ajustes'], summary: 'Actualiza preferencias (registra histórico si cambia presupuesto)'),
            processor: SettingsUpdateProcessor::class,
        ),
    ],
)]
final class SettingsResource
{
    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $name = '';

    #[Assert\Length(max: 100)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $country = 'España';

    #[Assert\Choice(choices: ['es', 'en'])]
    public string $lang = 'es';

    #[Assert\Choice(choices: ['EUR', 'USD', 'GBP'])]
    public string $currency = 'EUR';

    #[Assert\NotBlank]
    #[SublyAssert\SafeTimeZone]
    public string $zone = 'Europe/Madrid';

    #[Assert\Choice(choices: ['system', 'light', 'dark'])]
    public string $theme = 'system';

    #[Assert\Choice(choices: ['0', '1'])]
    public string $first = '1';

    #[Assert\Choice(choices: ['local', 'ISO'])]
    public string $format = 'local';

    #[SublyAssert\MoneyString]
    public string $budget = '0';

    #[SublyAssert\MoneyString]
    public string $yearly = '0';

    #[SublyAssert\MoneyString]
    public string $goal = '0';

    #[SublyAssert\MoneyString(maxValue: '100')]
    public string $reduce = '0';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $categories = '';

    #[Assert\Length(max: 2000)]
    #[SublyAssert\NoSensitiveNumbers]
    public string $tags = '';

    public bool $done = false;
    public bool $email = false;
    public bool $push = false;
    public bool $weekly = false;
    public bool $monthly = false;

    #[SublyAssert\OffsetsList]
    public string $days = '0,1,3';

    #[SublyAssert\OffsetsList(budgetThresholds: true)]
    public string $thresholds = '50,75,90,100';

    /** @var list<string> */
    #[Assert\Count(max: 5)]
    public array $modules = ['trend', 'categories', 'upcoming', 'expensive', 'alerts'];

    /** @var array<string, string> */
    public array $manual = ['EUR' => '1'];

    #[SublyAssert\CivilDateString(allowEmpty: true)]
    public string $rateDate = '';

    /** @var list<array<string, mixed>>|null */
    #[Assert\Count(max: 10)]
    public ?array $items = null;
}
