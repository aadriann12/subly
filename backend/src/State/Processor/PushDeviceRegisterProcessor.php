<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PushDeviceCommand;
use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\Notification\WebPushSender;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Infrastructure\Persistence\NotificationRepository;
use App\Security\RevisionHeaderHelper;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<PushDeviceCommand, JsonResponse>
 */
final readonly class PushDeviceRegisterProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private NotificationRepository $notifications,
        private RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        $request = $this->requestStack->getCurrentRequest();
        $expectedRevision = RevisionHeaderHelper::requireExpectedRevision($request);

        if (preg_match(WebPushSender::ENDPOINT_ALLOWLIST_REGEX, $data->endpoint) !== 1) {
            throw new DomainValidationException('Proveedor de notificaciones push no permitido.');
        }
        $auth = (string) ($data->keys['auth'] ?? '');
        $p256dh = (string) ($data->keys['p256dh'] ?? '');
        if ($auth === '' || \strlen($auth) > 100 || $p256dh === '' || \strlen($p256dh) > 200) {
            throw new DomainValidationException('Claves Push inválidas.');
        }

        $newRevision = $this->tx->inUserWriteTransaction(
            $user->id,
            $expectedRevision,
            'device',
            function (Connection $conn, int $rev) use ($user, $data, $auth, $p256dh): int {
                $this->notifications->registerPushDevice($conn, $user->id, [
                    'endpoint' => $data->endpoint,
                    'keys' => ['auth' => $auth, 'p256dh' => $p256dh],
                ]);

                return $rev;
            },
        );

        RevisionHeaderHelper::recordNewRevision($request, $newRevision);

        return new JsonResponse(['registered' => true, 'revision' => $newRevision], Response::HTTP_CREATED);
    }
}
