<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Infrastructure\Auth\SupabaseAuthAdminInterface;
use Doctrine\DBAL\Connection;

final class DatabaseSupabaseAuthAdmin implements SupabaseAuthAdminInterface
{
    /** @var list<string> */
    public array $deletedUsers = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function reset(): void
    {
        $this->deletedUsers = [];
    }

    public function deleteUser(string $uid): void
    {
        $normalized = strtolower($uid);
        $this->deletedUsers[] = $normalized;
        $this->connection->executeStatement('DELETE FROM auth.users WHERE id = :id', ['id' => $normalized]);
    }
}
