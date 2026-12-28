<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Notification\PushSenderInterface;

final class SpyPushSender implements PushSenderInterface
{
    /** @var list<array{endpoint: string, tag: string}> */
    public array $sent = [];

    public function reset(): void
    {
        $this->sent = [];
    }

    public function send(array $subscription, string $tag): void
    {
        $this->sent[] = [
            'endpoint' => $subscription['endpoint'],
            'tag' => $tag,
        ];
    }
}
