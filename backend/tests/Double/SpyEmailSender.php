<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Notification\EmailSenderInterface;

final class SpyEmailSender implements EmailSenderInterface
{
    /** @var list<array{to: string, subject: string, body: string, idempotencyKey: string}> */
    public array $sent = [];

    public function reset(): void
    {
        $this->sent = [];
    }

    public function send(string $toEmail, string $subject, string $body, string $idempotencyKey): void
    {
        $this->sent[] = [
            'to' => $toEmail,
            'subject' => $subject,
            'body' => $body,
            'idempotencyKey' => $idempotencyKey,
        ];
    }
}
