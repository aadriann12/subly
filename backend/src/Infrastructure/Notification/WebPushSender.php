<?php

declare(strict_types=1);

namespace App\Infrastructure\Notification;

/**
 * Adaptador Web Push VAPID.
 *
 * En esta versión educativa no se añade la librería nativa minishlink/web-push para evitar
 * dependencias criptográficas adicionales no verificadas en staging. Valida la allowlist y
 * falla de forma explícita si se invoca en vivo sin dicho adaptador real.
 */
final readonly class WebPushSender implements PushSenderInterface
{
    public const ENDPOINT_ALLOWLIST_REGEX = '#^https://(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com)/[\w:/=-]+$#';

    public function __construct(
        private string $vapidPublicKey,
        private string $vapidPrivateKey,
        private string $vapidContact,
    ) {
    }

    public function send(array $subscription, string $tag): void
    {
        if ($this->vapidPublicKey === '' || $this->vapidPrivateKey === '' || $this->vapidContact === '') {
            throw new \RuntimeException('Claves VAPID no configuradas.');
        }
        if (preg_match(self::ENDPOINT_ALLOWLIST_REGEX, $subscription['endpoint']) !== 1) {
            throw new \InvalidArgumentException('Endpoint Push no permitido.');
        }

        throw new \RuntimeException('Entrega Web Push real requiere configurar minishlink/web-push (RFC 8291 + ES256 VAPID) en staging.');
    }
}
