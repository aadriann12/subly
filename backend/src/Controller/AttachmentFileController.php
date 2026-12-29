<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Exception\DomainConflictException;
use App\Domain\Exception\DomainForbiddenException;
use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\LedgerRepository;
use App\Infrastructure\Storage\AttachmentSanitizer;
use App\Infrastructure\Storage\StorageClientInterface;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/files/{id}', name: 'subly_file_', requirements: ['id' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'])]
final readonly class AttachmentFileController
{
    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private LedgerRepository $ledger,
        private StorageClientInterface $storage,
    ) {
    }

    #[Route('', name: 'upload', methods: ['POST'])]
    public function upload(string $id, Request $request): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fileId = strtolower($id);
        $subId = strtolower($request->query->getString('sub', ''));
        if (preg_match(self::UUID_REGEX, $subId) !== 1) {
            throw new DomainValidationException('Parámetro sub (UUID) inválido o ausente.');
        }
        $logo = $request->query->has('logo') && $request->query->getString('logo') !== '0';

        // Verifica propiedad de la suscripción y ausencia de duplicado bajo RLS 'authenticated'.
        $state = $this->tx->inReadOnlyUserTransaction(
            $user->id,
            fn (Connection $conn): array => [
                'ownsSub' => $this->ledger->hasSubscription($conn, $user->id, $subId),
                'exists' => $this->ledger->getAttachment($conn, $user->id, $fileId) !== null,
            ],
        );
        if (!$state['ownsSub']) {
            throw new DomainForbiddenException('Suscripción no encontrada o sin permiso.');
        }
        if ($state['exists']) {
            throw new DomainConflictException('Ya existe un archivo adjunto con ese identificador.');
        }

        $sanitized = AttachmentSanitizer::sanitize($request->getContent(), $logo);
        $path = $user->id.'/'.$fileId;

        $uploaded = false;
        try {
            $this->storage->upload($path, $sanitized['bytes'], $sanitized['contentType']);
            $uploaded = true;
            $this->tx->inSystemTransaction(function (Connection $conn) use ($user, $fileId, $subId, $logo, $sanitized): void {
                $conn->executeStatement(
                    "INSERT INTO sc.audit_logs(actor, action) VALUES (:actor, 'file.upload')",
                    ['actor' => $user->id],
                );
                $this->tx->scope($user->id);
                $this->ledger->insertAttachment($conn, $user->id, $fileId, $subId, [
                    'logo' => $logo,
                    'contentType' => $sanitized['contentType'],
                ]);
            });
        } catch (\Throwable $e) {
            // Evita archivos huérfanos en Storage solo si la subida fue nueva y no hubo colisión con un registro existente.
            if ($uploaded && !$e instanceof UniqueConstraintViolationException) {
                try {
                    $this->storage->remove([$path]);
                } catch (\Throwable) {
                }
            }
            throw $e;
        }

        return new JsonResponse([
            'id' => $fileId,
            'sub' => $subId,
            'logo' => $logo,
            'contentType' => $sanitized['contentType'],
        ], Response::HTTP_CREATED);
    }

    #[Route('', name: 'download', methods: ['GET'])]
    public function download(string $id): Response
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fileId = strtolower($id);

        $row = $this->tx->inReadOnlyUserTransaction(
            $user->id,
            fn (Connection $conn): ?array => $this->ledger->getAttachment($conn, $user->id, $fileId),
        );
        if ($row === null) {
            throw new DomainForbiddenException('Archivo no encontrado o sin permiso.');
        }

        $bytes = $this->storage->download($user->id.'/'.$fileId);
        if ($bytes === null) {
            return new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => 'El objeto binario no está disponible en almacenamiento.',
            ], Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/problem+json']);
        }

        $contentType = (string) ($row['data']['contentType'] ?? 'application/pdf');
        $isSafeLogo = !empty($row['data']['logo']) && $contentType === 'image/png';
        $extension = $contentType === 'image/png' ? 'png' : 'pdf';

        // Nunca servir PDF arbitrarios inline: siempre como attachment.
        $disposition = $isSafeLogo
            ? 'inline'
            : sprintf('attachment; filename="receipt.%s"', $extension);

        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => $contentType,
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('', name: 'delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $fileId = strtolower($id);

        $row = $this->tx->inReadOnlyUserTransaction(
            $user->id,
            fn (Connection $conn): ?array => $this->ledger->getAttachment($conn, $user->id, $fileId),
        );
        if ($row === null) {
            throw new DomainForbiddenException('Archivo no encontrado o sin permiso.');
        }

        $this->storage->remove([$user->id.'/'.$fileId]);
        $this->tx->inSystemTransaction(function (Connection $conn) use ($user, $fileId): void {
            $conn->executeStatement(
                "INSERT INTO sc.audit_logs(actor, action) VALUES (:actor, 'file.delete')",
                ['actor' => $user->id],
            );
            $this->tx->scope($user->id);
            $this->ledger->deleteAttachment($conn, $user->id, $fileId);
        });

        return new JsonResponse(['deleted' => true], Response::HTTP_OK);
    }
}
