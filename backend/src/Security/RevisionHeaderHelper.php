<?php

declare(strict_types=1);

namespace App\Security;

use App\Domain\Exception\DomainConflictException;
use Symfony\Component\HttpFoundation\Request;

final class RevisionHeaderHelper
{
    public static function requireExpectedRevision(?Request $request, ?int $dtoRevision = null): int
    {
        if ($dtoRevision !== null) {
            if ($dtoRevision < 0) {
                throw new DomainConflictException('Revisión esperada inválida.');
            }

            return $dtoRevision;
        }
        if ($request === null) {
            throw new DomainConflictException('Falta la revisión esperada (X-Subly-Revision).');
        }

        $header = $request->headers->get('X-Subly-Revision') ?? $request->headers->get('If-Match');
        if ($header === null || trim($header) === '') {
            throw new DomainConflictException('Falta la cabecera X-Subly-Revision o If-Match.');
        }

        $cleaned = trim($header, " \t\"");
        if (preg_match('/^\d+$/', $cleaned) !== 1) {
            throw new DomainConflictException('Formato inválido en X-Subly-Revision.');
        }

        return (int) $cleaned;
    }

    public static function recordNewRevision(?Request $request, int $revision): void
    {
        $request?->attributes->set('_subly_new_revision', $revision);
    }
}
