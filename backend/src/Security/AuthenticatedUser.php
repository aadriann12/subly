<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final readonly class AuthenticatedUser implements UserInterface
{
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public bool $isAdmin,
        public string $plan,
        public int $revision,
        public bool $suspended,
    ) {
    }

    public function getRoles(): array
    {
        if ($this->id === 'system:cron') {
            return ['ROLE_CRON'];
        }
        $roles = ['ROLE_USER'];
        if ($this->isAdmin) {
            $roles[] = 'ROLE_ADMIN';
        }

        return $roles;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        if ($this->id === '') {
            throw new \LogicException('El identificador del usuario autenticado no puede estar vacío.');
        }

        return $this->id;
    }
}
