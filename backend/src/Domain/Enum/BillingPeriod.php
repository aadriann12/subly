<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum BillingPeriod: string
{
    case DAILY = 'daily';
    case WEEKLY = 'weekly';
    case FORTNIGHT = 'fortnight';
    case MONTHLY = 'monthly';
    case BIMONTHLY = 'bimonthly';
    case QUARTER = 'quarter';
    case HALF = 'half';
    case YEAR = 'year';
    case YEARS = 'years';
    case CUSTOM = 'custom';
    case ONCE = 'once';
    case PREPAID = 'prepaid';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
