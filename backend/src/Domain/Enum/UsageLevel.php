<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum UsageLevel: string
{
    case UNKNOWN = 'unknown';
    case LOW = 'low';
    case MEDIUM = 'medium';
    case HIGH = 'high';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
