<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

enum PrivateTable: string
{
    case SUBSCRIPTIONS = 'subscriptions';
    case PAYMENTS = 'payments';
    case SUBSCRIPTION_EVENTS = 'subscription_events';
    case PAYMENT_METHODS = 'payment_methods';
    case BUDGETS = 'budgets';
    case SAVINGS_RECOMMENDATIONS = 'savings_recommendations';

    public function hasSubscriptionForeignKey(): bool
    {
        return $this === self::PAYMENTS || $this === self::SUBSCRIPTION_EVENTS;
    }

    /** @return list<self> */
    public static function all(): array
    {
        return self::cases();
    }
}
