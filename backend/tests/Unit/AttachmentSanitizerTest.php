<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainConflictException;
use App\Infrastructure\Storage\AttachmentSanitizer;
use PHPUnit\Framework\TestCase;

final class AttachmentSanitizerTest extends TestCase
{
    public function testReencodesValidPngAndResizesLogo(): void
    {
        $im = imagecreatetruecolor(400, 200);
        self::assertNotFalse($im);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        $sanitized = AttachmentSanitizer::sanitize($png, true);
        self::assertSame('image/png', $sanitized['contentType']);
        $info = getimagesizefromstring($sanitized['bytes']);
        self::assertIsArray($info);
        self::assertSame(192, $info[0]);
    }

    public function testAcceptsBenignPdfAndRejectsJavaScriptPdf(): void
    {
        $safePdf = "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF";
        $result = AttachmentSanitizer::sanitize($safePdf, false);
        self::assertSame('application/pdf', $result['contentType']);

        $evilPdf = "%PDF-1.4\n/OpenAction << /S /JavaScript /JS (app.alert(1)) >>\n%%EOF";
        $this->expectException(DomainConflictException::class);
        AttachmentSanitizer::sanitize($evilPdf, false);
    }

    public function testRejectsFakeMimeHeader(): void
    {
        $this->expectException(DomainConflictException::class);
        AttachmentSanitizer::sanitize('<html><script>alert(1)</script></html>', false);
    }
}
