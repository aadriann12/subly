<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exception\DomainConflictException;
use App\Infrastructure\Storage\AttachmentSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testAcceptsPdf20Header(): void
    {
        $safePdf = "%PDF-2.0\n1 0 obj<<>>endobj\n%%EOF";
        $result = AttachmentSanitizer::sanitize($safePdf, false);
        self::assertSame('application/pdf', $result['contentType']);
    }

    #[DataProvider('provideUnsafePdfs')]
    public function testRejectsUnsafePdfHeadersAndTokens(string $pdf): void
    {
        $this->expectException(DomainConflictException::class);
        AttachmentSanitizer::sanitize($pdf, false);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsafePdfs(): iterable
    {
        yield 'URI' => ["%PDF-1.4\n/URI (https://evil.example)\n%%EOF"];
        yield 'ObjStm' => ["%PDF-1.4\n/Type /ObjStm\n%%EOF"];
        yield 'SubmitForm' => ["%PDF-1.4\n/S /SubmitForm\n%%EOF"];
        yield 'ImportData' => ["%PDF-1.4\n/S /ImportData\n%%EOF"];
        yield 'GoToR' => ["%PDF-1.4\n/S /GoToR\n%%EOF"];
        yield 'GoToE' => ["%PDF-1.4\n/S /GoToE\n%%EOF"];
        yield 'hex encoded URI' => ["%PDF-1.4\n/U#52I (https://evil.example)\n%%EOF"];
        yield 'invalid PDF version 9.0' => ["%PDF-9.0\n%%EOF"];
    }
}
