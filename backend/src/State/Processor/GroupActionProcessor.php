<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\GroupResource;
use App\Domain\Enum\Currency;
use App\Domain\Exception\DomainForbiddenException;
use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\GroupRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<GroupResource|null, JsonResponse>
 */
final readonly class GroupActionProcessor implements ProcessorInterface
{
    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const MAX_AMOUNT_CENTS = 99999999999;

    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private GroupRepository $groups,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $payload = $data instanceof GroupResource ? $data : new GroupResource();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request, $payload->revision);
        $op = (string) ($request?->attributes->get('_group_op') ?? '');

        $gid = isset($uriVariables['id']) && \is_string($uriVariables['id']) ? strtolower($uriVariables['id']) : '';
        $memberParam = isset($uriVariables['memberId']) && \is_string($uriVariables['memberId']) ? strtolower($uriVariables['memberId']) : '';

        $result = $this->tx->inPrivilegedWriteTransaction(
            $user->id,
            $expectedRevision,
            'group',
            function (Connection $conn, int $newRevision) use ($user, $op, $payload, $gid, $memberParam): array {
                return match ($op) {
                    'create' => [
                        'id' => $this->groups->create($conn, $user->id, $this->requireName($payload->name)),
                        'revision' => $newRevision,
                    ],
                    'delete' => $this->runVoid(
                        fn () => $this->groups->deleteGroup($conn, $user->id, $this->requireUuid($gid)),
                        $newRevision,
                    ),
                    'invite' => [
                        'token' => $this->groups->createInvitation($conn, $user->id, $this->requireUuid($gid)),
                        'revision' => $newRevision,
                    ],
                    'accept' => [
                        'gid' => $this->groups->acceptInvitation($conn, $user->id, $this->requireToken($payload->token)),
                        'revision' => $newRevision,
                    ],
                    'reject' => $this->runVoid(
                        fn () => $this->groups->rejectInvitation($conn, $this->requireToken($payload->token)),
                        $newRevision,
                    ),
                    'remove' => $this->runVoid(
                        fn () => $this->groups->removeMember($conn, $user->id, $this->requireUuid($gid), $this->requireUuid($memberParam ?: ($payload->member ?? ''))),
                        $newRevision,
                    ),
                    'share' => [
                        'id' => $this->groups->shareSubscription(
                            $conn,
                            $user->id,
                            $this->requireUuid($gid),
                            $this->requireName($payload->name),
                            $this->requireAmount($payload->amount),
                            $this->requireCurrency($payload->currency),
                            $this->validateShares($payload->shares),
                        ),
                        'revision' => $newRevision,
                    ],
                    'pay' => [
                        'id' => $this->groups->recordContribution(
                            $conn,
                            $user->id,
                            $this->requireUuid($gid),
                            $this->requireUuid((string) ($payload->share ?? '')),
                            $this->requireUuid((string) ($payload->member ?? '')),
                            $this->requireAmount($payload->amount),
                        ),
                        'revision' => $newRevision,
                    ],
                    'notify' => $this->runVoid(
                        fn () => $this->groups->notifyMember($conn, $user->id, $this->requireUuid($gid), $this->requireUuid($memberParam ?: ($payload->member ?? ''))),
                        $newRevision,
                    ),
                    default => throw new DomainForbiddenException('Operación de grupo no permitida.'),
                };
            },
            'groups',
        );

        RevisionHeaderHelper::recordNewRevision($request, (int) $result['revision']);
        $status = \in_array($op, ['create', 'invite', 'share', 'pay'], true) ? Response::HTTP_CREATED : Response::HTTP_OK;

        return new JsonResponse($result, $status);
    }

    /**
     * @param callable(): void $fn
     * @return array{ok: bool, revision: int}
     */
    private function runVoid(callable $fn, int $newRevision): array
    {
        $fn();

        return ['ok' => true, 'revision' => $newRevision];
    }

    private function requireUuid(string $value): string
    {
        if (preg_match(self::UUID_REGEX, $value) !== 1) {
            throw new DomainValidationException('Identificador UUID inválido.');
        }

        return strtolower($value);
    }

    private function requireName(?string $name): string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '' || mb_strlen($trimmed) > 100 || str_contains($trimmed, "\0")) {
            throw new DomainValidationException('Nombre de grupo o reparto inválido (1-100 caracteres).');
        }

        return $trimmed;
    }

    private function requireToken(?string $token): string
    {
        $val = (string) $token;
        if (preg_match('/^[0-9a-f]{64}$/', $val) !== 1) {
            throw new DomainValidationException('Token de invitación inválido.');
        }

        return $val;
    }

    private function requireAmount(?int $amount): int
    {
        if ($amount === null || $amount <= 0 || $amount > self::MAX_AMOUNT_CENTS) {
            throw new DomainValidationException('Importe en céntimos enteros inválido.');
        }

        return $amount;
    }

    private function requireCurrency(?string $currency): string
    {
        $val = (string) $currency;
        if (Currency::tryFrom($val) === null) {
            throw new DomainValidationException('Divisa no permitida.');
        }

        return $val;
    }

    /**
     * @param array<string, int>|null $shares
     * @return array<string, int>|null
     */
    private function validateShares(?array $shares): ?array
    {
        if ($shares === null) {
            return null;
        }
        $clean = [];
        foreach ($shares as $memberId => $cents) {
            $clean[$this->requireUuid((string) $memberId)] = $this->requireAmount($cents);
        }

        return $clean;
    }
}
