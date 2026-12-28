<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\NotificationResource;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\NotificationRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<NotificationResource, void>
 */
final readonly class NotificationClearProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private NotificationRepository $notifications,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'clear',
            function (Connection $conn, int $newRevision) use ($user, $request): void {
                $this->notifications->clearForUser($conn, $user->id);
                RevisionHeaderHelper::recordNewRevision($request, $newRevision);
            },
        );
    }
}
