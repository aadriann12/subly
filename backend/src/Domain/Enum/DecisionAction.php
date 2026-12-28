<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum DecisionAction: string
{
    case ACCEPT = 'accept';
    case DISMISS = 'dismiss';
    case LATER = 'later';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
