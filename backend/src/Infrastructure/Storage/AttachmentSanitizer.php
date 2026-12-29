<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainValidationException;

final class AttachmentSanitizer
{
    public const MAX_BYTES = 2097152;
    private const MAX_PIXELS = 16000000;
    private const PDF_FORBIDDEN_TOKENS = [
        '/JavaScript',
        '/JS',
        '/Launch',
        '/OpenAction',
        '/AA',
        '/EmbeddedFile',
        '/RichMedia',
        '/URI',
        '/SubmitForm',
        '/ImportData',
        '/GoToR',
        '/GoToE',
        '/ObjStm',
    ];

    /**
     * Valida y sanea adjuntos PNG, JPEG o PDF.
     * Las imágenes se decodifican y re-codifican a PNG eliminando metadatos EXIF/payloads ocultos.
     * Los PDF con acciones activas potencialmente maliciosas se rechazan.
     *
     * @return array{bytes: string, contentType: string, extension: string}
     */
    public static function sanitize(string $bytes, bool $logo): array
    {
        $size = \strlen($bytes);
        if ($size < 8) {
            throw new DomainConflictException('El archivo está vacío o es demasiado pequeño.');
        }
        if ($size > self::MAX_BYTES) {
            throw new DomainValidationException('El archivo supera el límite de 2 MB.');
        }

        $isPdf = preg_match('/^%PDF-[12]\.\d/', $bytes) === 1;
        if (!$logo && $isPdf) {
            if (!str_contains(substr($bytes, -1024), '%%EOF')) {
                throw new DomainConflictException('PDF incompleto.');
            }
            $decoded = preg_replace_callback('/#([0-9a-f]{2})/i', static fn (array $m): string => chr((int) hexdec($m[1])), $bytes);
            foreach (self::PDF_FORBIDDEN_TOKENS as $token) {
                if (preg_match('/'.preg_quote($token, '/').'(?![A-Za-z])/', $decoded ?? $bytes) !== 0) {
                    throw new DomainConflictException('El PDF contiene acciones activas no permitidas por seguridad.');
                }
            }

            return [
                'bytes' => $bytes,
                'contentType' => 'application/pdf',
                'extension' => 'pdf',
            ];
        }

        $isPng = str_starts_with($bytes, "\x89PNG\r\n\x1a\n");
        $isJpeg = str_starts_with($bytes, "\xff\xd8");
        if (!$isPng && !$isJpeg) {
            throw new DomainConflictException('Formato no permitido. Usa PNG, JPEG o PDF (sin scripts).');
        }

        $info = @getimagesizefromstring($bytes);
        if (!\is_array($info)) {
            throw new DomainConflictException('Imagen corrupta o no legible.');
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width <= 0 || $height <= 0 || ($width * $height) > self::MAX_PIXELS) {
            throw new DomainConflictException('Las dimensiones de la imagen superan el máximo permitido (16 MP).');
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new DomainConflictException('No se pudo decodificar la imagen.');
        }

        $maxWidth = $logo ? 192 : 1800;
        $target = $image;
        if (max($width, $height) > $maxWidth) {
            $scale = $maxWidth / max($width, $height);
            $maxWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $resized = imagecreatetruecolor($maxWidth, $newHeight);
            if ($resized === false) {
                imagedestroy($image);
                throw new \RuntimeException('No se pudo redimensionar la imagen.');
            }
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefill($resized, 0, 0, $transparent);
            }
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $target = $resized;
        } else {
            imagealphablending($target, false);
            imagesavealpha($target, true);
        }

        ob_start();
        $ok = imagepng($target, null, 6);
        $cleanBytes = (string) ob_get_clean();
        imagedestroy($target);

        if (!$ok || $cleanBytes === '') {
            throw new \RuntimeException('No se pudo re-codificar la imagen a PNG.');
        }
        if (\strlen($cleanBytes) > self::MAX_BYTES) {
            throw new DomainValidationException('La imagen procesada supera los 2 MB.');
        }

        return [
            'bytes' => $cleanBytes,
            'contentType' => 'image/png',
            'extension' => 'png',
        ];
    }
}
