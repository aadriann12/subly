<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification;

interface EmailSenderInterface
{
    public function send(string $toEmail, string $subject, string $body, string $idempotencyKey): void;
}
