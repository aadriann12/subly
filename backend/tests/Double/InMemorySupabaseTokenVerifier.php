<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Auth\SupabaseTokenVerifierInterface;
use App\Infrastructure\Auth\SupabaseUserIdentity;

final class InMemorySupabaseTokenVerifier implements SupabaseTokenVerifierInterface
{
    /** @var array<string, SupabaseUserIdentity> */
    private array $tokens = [];

    public function register(string $token, SupabaseUserIdentity $identity): void
    {
        $this->tokens[$token] = $identity;
    }

    public function reset(): void
    {
        $this->tokens = [];
    }

    public function verify(string $bearerToken): ?SupabaseUserIdentity
    {
        return $this->tokens[$bearerToken] ?? null;
    }
}
