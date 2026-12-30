<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Infrastructure\Storage\SupabaseStorageClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SupabaseStorageClientTest extends TestCase
{
    public function testUploadSendsXUpsertFalseHeader(): void
    {
        /** @var array<string, mixed> $capturedOptions */
        $capturedOptions = [];
        $capturedMethod = '';
        $capturedUrl = '';

        $mockClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$capturedMethod, &$capturedUrl, &$capturedOptions): MockResponse {
            $capturedMethod = $method;
            $capturedUrl = $url;
            $capturedOptions = $options;

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $storage = new SupabaseStorageClient($mockClient, 'https://proj.supabase.co/', 'service-key');
        $storage->upload('11111111-1111-1111-1111-111111111111/22222222-2222-2222-2222-222222222222', '%PDF-1.4\n%%EOF', 'application/pdf');

        self::assertSame('POST', $capturedMethod);
        self::assertSame('https://proj.supabase.co/storage/v1/object/receipts/11111111-1111-1111-1111-111111111111/22222222-2222-2222-2222-222222222222', $capturedUrl);
        $headers = $capturedOptions['normalized_headers'] ?? [];
        self::assertIsArray($headers);
        self::assertSame(['x-upsert: false'], $headers['x-upsert'] ?? null);
    }
}
