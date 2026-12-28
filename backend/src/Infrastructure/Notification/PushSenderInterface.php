<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification;

interface PushSenderInterface
{
    /**
     * @param array{endpoint: string, keys: array{auth: string, p256dh: string}} $subscription
     */
    public function send(array $subscription, string $tag): void;
}
