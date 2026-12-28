<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\AdminResource;
use App\Domain\Exception\DomainForbiddenException;
use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\Persistence\AdminRepository;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Security\RevisionHeaderHelper;
use App\Security\Voter\AdminVoter;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<AdminResource|null, JsonResponse>
 */
final readonly class AdminActionProcessor implements ProcessorInterface
{
    private const ALLOWED_FLAGS = ['stats', 'groups', 'saving', 'files'];
    private const DOMAIN_REGEX = '/^[a-z0-9.-]+\.[a-z]+$/';
    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private AdminRepository $adminRepo,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        if (!$this->security->isGranted(AdminVoter::MANAGE)) {
            throw new DomainForbiddenException('Se requiere rol de administrador.');
        }

        $request = $this->requestStack->getCurrentRequest();
        $payload = $data instanceof AdminResource ? $data : new AdminResource();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request, $payload->revision);
        $action = (string) ($request?->attributes->get('_admin_action') ?? '');
        $idParam = isset($uriVariables['id']) && \is_string($uriVariables['id']) ? strtolower($uriVariables['id']) : '';
        $nameParam = isset($uriVariables['name']) && \is_string($uriVariables['name']) ? $uriVariables['name'] : '';

        $newRevision = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'manage.'.mb_substr($action, 0, 20),
            function (Connection $conn, int $rev) use ($action, $payload, $idParam, $nameParam): int {
                match ($action) {
                    'suspend' => $this->adminRepo->suspendUser(
                        $conn,
                        $this->requireUuid($idParam),
                        $payload->suspended ?? throw new DomainValidationException('Indica suspended (true/false).'),
                    ),
                    'resolve' => $this->adminRepo->resolveReport($conn, $this->requireUuid($idParam)),
                    'category' => $this->adminRepo->addCategory($conn, $this->requireName($payload->name)),
                    'provider' => $this->adminRepo->upsertProvider(
                        $conn,
                        $this->requireName($payload->name),
                        $this->requireDomain($payload->domain),
                        $this->requireName($payload->category),
                    ),
                    'flag' => $this->adminRepo->setFeatureFlag(
                        $conn,
                        $this->requireFlag($nameParam ?: (string) $payload->name),
                        $payload->enabled ?? throw new DomainValidationException('Indica enabled (true/false).'),
                    ),
                    default => throw new DomainForbiddenException('Acción de administración no permitida.'),
                };

                return $rev;
            },
        );

        RevisionHeaderHelper::recordNewRevision($request, $newRevision);

        return new JsonResponse(['ok' => true, 'action' => $action, 'revision' => $newRevision], Response::HTTP_OK);
    }

    private function requireUuid(string $value): string
    {
        if (preg_match(self::UUID_REGEX, $value) !== 1) {
            throw new DomainValidationException('UUID inválido.');
        }

        return strtolower($value);
    }

    private function requireName(?string $value): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '' || mb_strlen($trimmed) > 100 || str_contains($trimmed, "\0")) {
            throw new DomainValidationException('Nombre inválido (1-100 caracteres).');
        }

        return $trimmed;
    }

    private function requireDomain(?string $domain): string
    {
        $trimmed = strtolower(trim((string) $domain));
        if (preg_match(self::DOMAIN_REGEX, $trimmed) !== 1) {
            throw new DomainValidationException('Dominio inválido.');
        }

        return $trimmed;
    }

    private function requireFlag(string $flag): string
    {
        if (!\in_array($flag, self::ALLOWED_FLAGS, true)) {
            throw new DomainValidationException('Bandera no permitida.');
        }

        return $flag;
    }
}
