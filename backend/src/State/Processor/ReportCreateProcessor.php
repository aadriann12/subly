<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReportCommand;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<ReportCommand, JsonResponse>
 */
final readonly class ReportCreateProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $newRevision = $this->tx->inPrivilegedWriteTransaction(
            $user->id,
            $expectedRevision,
            'report',
            static function (Connection $conn, int $rev) use ($user, $data): int {
                $conn->executeStatement(
                    'INSERT INTO sc.reports(uid, body) VALUES (:uid, :body)',
                    ['uid' => $user->id, 'body' => trim($data->body)],
                );

                return $rev;
            },
        );

        RevisionHeaderHelper::recordNewRevision($request, $newRevision);

        return new JsonResponse(['created' => true, 'revision' => $newRevision], Response::HTTP_CREATED);
    }
}
