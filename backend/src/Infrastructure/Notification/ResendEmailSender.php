<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class ResendEmailSender implements EmailSenderInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $resendApiKey,
        private string $mailFrom,
    ) {
    }

    public function send(string $toEmail, string $subject, string $body, string $idempotencyKey): void
    {
        if ($this->resendApiKey === '' || $this->mailFrom === '') {
            throw new \RuntimeException('Servicio de correo no configurado.');
        }

        $response = $this->httpClient->request('POST', 'https://api.resend.com/emails', [
            'headers' => [
                'Authorization' => 'Bearer '.$this->resendApiKey,
                'Idempotency-Key' => $idempotencyKey,
            ],
            'json' => [
                'from' => $this->mailFrom,
                'to' => $toEmail,
                'subject' => $subject,
                'text' => $body,
            ],
            'timeout' => 8.0,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('Fallo al enviar correo mediante Resend.');
        }
    }
}
