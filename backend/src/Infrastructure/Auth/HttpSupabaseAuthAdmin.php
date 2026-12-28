<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class HttpSupabaseAuthAdmin implements SupabaseAuthAdminInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $supabaseUrl,
        private string $serviceRoleKey,
    ) {
    }

    public function deleteUser(string $uid): void
    {
        if ($this->supabaseUrl === '' || $this->serviceRoleKey === '') {
            throw new \RuntimeException('Eliminación en Supabase Auth no configurada.');
        }
        $baseUrl = rtrim($this->supabaseUrl, '/');
        if (!str_starts_with($baseUrl, 'https://')) {
            throw new \RuntimeException('SUPABASE_URL debe utilizar HTTPS.');
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uid) !== 1) {
            throw new \InvalidArgumentException('UUID de usuario inválido.');
        }

        $response = $this->httpClient->request('DELETE', $baseUrl.'/auth/v1/admin/users/'.strtolower($uid), [
            'headers' => [
                'Authorization' => 'Bearer '.$this->serviceRoleKey,
                'apikey' => $this->serviceRoleKey,
            ],
            'timeout' => 10.0,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('No se pudo eliminar la cuenta en Supabase Auth.');
        }
    }
}
