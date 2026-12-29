<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SupabaseStorageClient implements StorageClientInterface
{
    private const BUCKET = 'receipts';

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $supabaseUrl,
        private string $serviceRoleKey,
    ) {
    }

    public function upload(string $path, string $bytes, string $contentType): void
    {
        $this->assertConfigured();
        $url = sprintf('%s/storage/v1/object/%s/%s', $this->baseUrl(), self::BUCKET, $this->safePath($path));
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->serviceRoleKey,
                'apikey' => $this->serviceRoleKey,
                'Content-Type' => $contentType,
                'x-upsert' => 'false',
            ],
            'body' => $bytes,
            'timeout' => 10.0,
        ]);
        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('No se pudo almacenar el archivo.');
        }
    }

    public function download(string $path): ?string
    {
        $this->assertConfigured();
        $url = sprintf('%s/storage/v1/object/authenticated/%s/%s', $this->baseUrl(), self::BUCKET, $this->safePath($path));
        $response = $this->httpClient->request('GET', $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->serviceRoleKey,
                'apikey' => $this->serviceRoleKey,
            ],
            'timeout' => 10.0,
        ]);
        if ($response->getStatusCode() !== 200) {
            return null;
        }

        return $response->getContent(false);
    }

    public function remove(array $paths): void
    {
        if ($paths === []) {
            return;
        }
        $this->assertConfigured();
        $safe = array_map($this->safePath(...), $paths);
        $url = sprintf('%s/storage/v1/object/%s', $this->baseUrl(), self::BUCKET);
        $response = $this->httpClient->request('DELETE', $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->serviceRoleKey,
                'apikey' => $this->serviceRoleKey,
            ],
            'json' => ['prefixes' => $safe],
            'timeout' => 10.0,
        ]);
        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('No se pudieron eliminar los archivos.');
        }
    }

    public function listPrefix(string $prefix, int $limit = 100): array
    {
        $this->assertConfigured();
        $url = sprintf('%s/storage/v1/object/list/%s', $this->baseUrl(), self::BUCKET);
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Authorization' => 'Bearer '.$this->serviceRoleKey,
                'apikey' => $this->serviceRoleKey,
            ],
            'json' => ['prefix' => trim($prefix, '/'), 'limit' => $limit],
            'timeout' => 10.0,
        ]);
        if ($response->getStatusCode() >= 400) {
            throw new \RuntimeException('No se pudo listar el almacenamiento.');
        }
        $items = $response->toArray(false);
        $out = [];
        foreach ($items as $item) {
            if (\is_array($item) && isset($item['name']) && \is_string($item['name'])) {
                $out[] = $item['name'];
            }
        }

        return $out;
    }

    private function assertConfigured(): void
    {
        if ($this->supabaseUrl === '' || $this->serviceRoleKey === '') {
            throw new \RuntimeException('Almacenamiento privado no configurado.');
        }
    }

    private function baseUrl(): string
    {
        $base = rtrim($this->supabaseUrl, '/');
        if (!str_starts_with($base, 'https://')) {
            throw new \RuntimeException('SUPABASE_URL debe utilizar HTTPS.');
        }

        return $base;
    }

    private function safePath(string $path): string
    {
        if (str_contains($path, '..') || preg_match('#^[0-9a-f-]+/[0-9a-f-]+$#i', $path) !== 1) {
            throw new \InvalidArgumentException('Ruta de objeto inválida.');
        }

        return $path;
    }
}
