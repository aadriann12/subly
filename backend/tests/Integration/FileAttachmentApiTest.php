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

        // Rechaza PDF malicioso con /JavaScript y nuevos vectores (/URI, /ObjStm, /SubmitForm, %PDF-9.0).
        foreach ([
            "%PDF-1.4\n/JavaScript (alert(1))\n%%EOF",
            "%PDF-1.4\n/URI (https://evil.example)\n%%EOF",
            "%PDF-1.4\n/Type /ObjStm\n%%EOF",
            "%PDF-1.4\n/S /SubmitForm\n%%EOF",
            "%PDF-9.0\n%%EOF",
        ] as $unsafePdf) {
            $evilId = strtolower(Uuid::v4()->toRfc4122());
            $this->client->request('POST', '/api/v1/files/'.$evilId.'?sub='.$sub['id'], server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
                'CONTENT_TYPE' => 'application/pdf',
            ], content: $unsafePdf);
            self::assertResponseStatusCodeSame(409);
        }

        // Sube PDF benigno -> descarga como attachment y Bob recibe 403.
        $pdfId = strtolower(Uuid::v4()->toRfc4122());
        $originalPdf = "%PDF-1.4\n%%EOF";
        $this->client->request('POST', '/api/v1/files/'.$pdfId.'?sub='.$sub['id'], server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'application/pdf',
        ], content: $originalPdf);
        self::assertResponseStatusCodeSame(201);

        // Subida con UUID duplicado devuelve 409 sin sobrescribir ni borrar el objeto previo.
        $this->client->request('POST', '/api/v1/files/'.$pdfId.'?sub='.$sub['id'], server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
            'CONTENT_TYPE' => 'application/pdf',
        ], content: "%PDF-1.4\n% intento de reemplazo\n%%EOF");
        self::assertResponseStatusCodeSame(409);
        self::assertArrayHasKey($alice['id'].'/'.$pdfId, $this->storage->objects);
        self::assertSame($originalPdf, $this->storage->objects[$alice['id'].'/'.$pdfId]['bytes']);
        self::assertSame(
            1,
            (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sc.audit_logs WHERE actor = :uid AND action = 'file.upload'",
                ['uid' => $alice['id']],
            ),
        );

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
        self::assertSame(
            2,
            (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sc.audit_logs WHERE actor = :uid AND action = 'file.upload'",
                ['uid' => $alice['id']],
            ),
        );

        $this->client->request('GET', '/api/v1/files/'.$logoId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('inline', $this->client->getResponse()->headers->get('Content-Disposition'));

        // Borrado de archivo elimina objeto, registra auditoría y encola limpieza en storage_cleanup.
        $this->client->request('DELETE', '/api/v1/files/'.$logoId, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$alice['token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertArrayNotHasKey($alice['id'].'/'.$logoId, $this->storage->objects);
        self::assertSame(
            1,
            (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sc.audit_logs WHERE actor = :uid AND action = 'file.delete'",
                ['uid' => $alice['id']],
            ),
        );

        // Borrado de cuenta limpia bucket privado y elimina usuario de auth.users.
        $this->apiRequest('POST', '/api/v1/account/erase', $alice['token'], ['confirm' => 'DELETE']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->storage->listPrefix($alice['id']));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM auth.users WHERE id = :id', ['id' => $alice['id']]));
    }
}
