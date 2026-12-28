<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

interface SupabaseAuthAdminInterface
{
    public function deleteUser(string $uid): void;
}
