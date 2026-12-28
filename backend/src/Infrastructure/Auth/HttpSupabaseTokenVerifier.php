<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class HttpSupabaseTokenVerifier implements SupabaseTokenVerifierInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $supabaseUrl,
        private string $supabasePublishableKey,
    ) {
    }

    public function verify(string $bearerToken): ?SupabaseUserIdentity
    {
        if ($this->supabaseUrl === '' || $this->supabasePublishableKey === '' || $bearerToken === '') {
            return null;
        }
        $baseUrl = rtrim($this->supabaseUrl, '/');
        if (!str_starts_with($baseUrl, 'https://')) {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', $baseUrl.'/auth/v1/user', [
                'headers' => [
                    'apikey' => $this->supabasePublishableKey,
                    'Authorization' => 'Bearer '.$bearerToken,
                ],
                'timeout' => 5.0,
            ]);
            if ($response->getStatusCode() !== 200) {
                return null;
            }
            $data = $response->toArray(false);
        } catch (\Throwable) {
            return null;
        }

        $id = strtolower((string) ($data['id'] ?? ''));
        $email = (string) ($data['email'] ?? '');
        $appMeta = \is_array($data['app_metadata'] ?? null) ? $data['app_metadata'] : [];
        $userMeta = \is_array($data['user_metadata'] ?? null) ? $data['user_metadata'] : [];
        $provider = (string) ($appMeta['provider'] ?? '');
        $confirmed = !empty($data['email_confirmed_at']);
        $name = mb_substr((string) ($userMeta['full_name'] ?? ''), 0, 100);

        if ($id === '' || $email === '' || preg_match('/^[0-9a-f-]{36}$/', $id) !== 1) {
            return null;
        }

        return new SupabaseUserIdentity(
            id: $id,
            email: $email,
            name: $name,
            provider: $provider,
            emailConfirmed: $confirmed,
        );
    }
}
