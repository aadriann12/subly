<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\AdminResource;
use App\Domain\Exception\DomainForbiddenException;
use App\Infrastructure\Persistence\AdminRepository;
use App\Infrastructure\Persistence\DatabaseTransactionManager;
use App\Security\Voter\AdminVoter;
use App\State\ResourceHydrator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<AdminResource>
 */
final readonly class AdminOverviewProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private DatabaseTransactionManager $tx,
        private AdminRepository $adminRepo,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminResource
    {
        $user = ResourceHydrator::requireUser($this->security);
        if (!$this->security->isGranted(AdminVoter::MANAGE)) {
            throw new DomainForbiddenException('Se requiere rol de administrador.');
        }

        return $this->tx->inReadOnlyUserTransaction($user->id, function (Connection $conn) use ($user): AdminResource {
            $overview = $this->adminRepo->getOverview($conn, $this->tx, $user->id);
            $out = new AdminResource();
            $out->profiles = $overview['profiles'];
            $out->jobs = $overview['jobs'];
            $out->reports = $overview['reports'];
            $out->audit_logs = $overview['audit_logs'];
            $out->stats = $overview['stats'];
            $out->signups = $overview['signups'];

            return $out;
        });
    }
}
