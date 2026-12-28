<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum SubscriptionState: string
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case CANCELLED = 'cancelled';
    case ENDING = 'ending';
    case TRIAL = 'trial';
    case EXPIRED = 'expired';
    case PENDING = 'pending';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
