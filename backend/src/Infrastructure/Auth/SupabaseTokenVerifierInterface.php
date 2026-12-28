<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

interface SupabaseTokenVerifierInterface
{
    public function verify(string $bearerToken): ?SupabaseUserIdentity;
}
