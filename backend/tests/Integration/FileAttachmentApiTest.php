<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Component\Uid\Uuid;

final class FileAttachmentApiTest extends PostgresTestCase
{
    public function testUploadSanitizeDownloadIsolationDeleteAndAccountErase(): void
    {
        $alice = $this->createTestUser('Alice');
        $bob = $this->createTestUser('Bob');
        $sub = $this->sampleSubscription();

        $this->apiRequest('POST', '/api/v1/subscriptions', $alice['token'], $sub, 0);
        self::assertResponseStatusCodeSame(201);

        // Rechaza PDF malicioso con /JavaScript.
        $evilId = strtolower(Uuid::v4()->toRfc4122());
        $this->client->request('POST', '/api/v1/files/'.$evilId.'?sub='.$sub['id'], server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'application/pdf',
        ], content: "%PDF-1.4\n/JavaScript (alert(1))\n%%EOF");
        self::assertResponseStatusCodeSame(409);

        // Sube PDF benigno -> descarga como attachment y Bob recibe 403.
        $pdfId = strtolower(Uuid::v4()->toRfc4122());
        $this->client->request('POST', '/api/v1/files/'.$pdfId.'?sub='.$sub['id'], server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'application/pdf',
        ], content: "%PDF-1.4\n%%EOF");
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/api/v1/files/'.$pdfId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));

        $this->client->request('GET', '/api/v1/files/'.$pdfId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$bob['token'],
        ]);
        self::assertResponseStatusCodeSame(403);

        // Sube PNG logo -> inline image/png.
        $im = imagecreatetruecolor(300, 300);
        self::assertNotFalse($im);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        $logoId = strtolower(Uuid::v4()->toRfc4122());
        $this->client->request('POST', '/api/v1/files/'.$logoId.'?sub='.$sub['id'].'&logo=1', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'image/png',
        ], content: $png);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/api/v1/files/'.$logoId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('inline', $this->client->getResponse()->headers->get('Content-Disposition'));

        // Borrado de archivo elimina objeto y encola limpieza en storage_cleanup.
        $this->client->request('DELETE', '/api/v1/files/'.$logoId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertArrayNotHasKey($alice['id'].'/'.$logoId, $this->storage->objects);

        // Borrado de cuenta limpia bucket privado y elimina usuario de auth.users.
        $this->apiRequest('POST', '/api/v1/account/erase', $alice['token'], ['confirm' => 'DELETE']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->storage->listPrefix($alice['id']));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM auth.users WHERE id = :id', ['id' => $alice['id']]));
    }
}
