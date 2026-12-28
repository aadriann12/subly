<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

final readonly class SupabaseUserIdentity
{
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $provider,
        public bool $emailConfirmed,
    ) {
    }
}
