<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Storage\StorageClientInterface;

final class InMemoryStorageClient implements StorageClientInterface
{
    /** @var array<string, array{bytes: string, contentType: string}> */
    public array $objects = [];

    public bool $failNextUpload = false;

    public function reset(): void
    {
        $this->objects = [];
        $this->failNextUpload = false;
    }

    public function upload(string $path, string $bytes, string $contentType): void
    {
        if ($this->failNextUpload) {
            $this->failNextUpload = false;
            throw new \RuntimeException('Simulated storage upload failure');
        }
        $this->objects[$path] = ['bytes' => $bytes, 'contentType' => $contentType];
    }

    public function download(string $path): ?string
    {
        return $this->objects[$path]['bytes'] ?? null;
    }

    public function remove(array $paths): void
    {
        foreach ($paths as $path) {
            unset($this->objects[$path]);
        }
    }

    public function listPrefix(string $prefix, int $limit = 100): array
    {
        $normalized = rtrim($prefix, '/').'/';
        $names = [];
        foreach (array_keys($this->objects) as $path) {
            if (str_starts_with($path, $normalized)) {
                $names[] = substr($path, \strlen($normalized));
                if (\count($names) >= $limit) {
                    break;
                }
            }
        }

        return $names;
    }
}
