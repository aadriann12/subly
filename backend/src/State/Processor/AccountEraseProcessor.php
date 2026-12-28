<?php

declare(strict_types=1);

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\AccountEraseCommand;
use App\Domain\Exception\DomainValidationException;
use App\Infrastructure\Auth\SupabaseAuthAdminInterface;
use App\Infrastructure\Storage\StorageClientInterface;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProcessorInterface<AccountEraseCommand, JsonResponse>
 */
final readonly class AccountEraseProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private Connection $connection,
        private StorageClientInterface $storage,
        private SupabaseAuthAdminInterface $authAdmin,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = ResourceHydrator::requireUser($this->security);
        if ($data->confirm !== 'DELETE') {
            throw new DomainValidationException('Confirma el borrado enviando confirm="DELETE".');
        }

        $this->connection->executeStatement(
            "INSERT INTO sc.audit_logs(actor, action) VALUES (:uid, 'erase')",
            ['uid' => $user->id],
        );

        // Borra objetos privados del bucket receipts antes de eliminar la cuenta en Auth.
        for ($i = 0; $i < 100; ++$i) {
            $names = $this->storage->listPrefix($user->id, 100);
            if ($names === []) {
                break;
            }
            $paths = array_map(static fn (string $name): string => $user->id.'/'.$name, $names);
            $this->storage->remove($paths);
        }

        $this->authAdmin->deleteUser($user->id);

        return new JsonResponse(['erased' => true], Response::HTTP_OK);
    }
}
