<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

interface StorageClientInterface
{
    public function upload(string $path, string $bytes, string $contentType): void;

    public function download(string $path): ?string;

    /**
     * @param list<string> $paths
     */
    public function remove(array $paths): void;

    /**
     * @return list<string>
     */
    public function listPrefix(string $prefix, int $limit = 100): array;
}
