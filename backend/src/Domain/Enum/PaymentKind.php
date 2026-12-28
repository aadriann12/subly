<?php

declare(strict_types=1);

namespace App\Domain\Enum;

enum PaymentKind: string
{
    case PAID = 'paid';
    case REFUND = 'refund';
    case FAILED = 'failed';
    case DISCOUNT = 'discount';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
