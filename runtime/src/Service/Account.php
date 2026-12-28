<?php

namespace App\Service;

final readonly class Account
{
    public function __construct(public string $uid, public bool $admin, public string $token)
    {
    }
}
