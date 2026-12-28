<?php

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class Problem extends \RuntimeException
{
    public function __construct(int $status)
    {
        parent::__construct('Subly', $status);
    }

    public static function status(\Throwable $error): int
    {
        if ($error instanceof self) {
            return $error->getCode();
        }
        if ($error instanceof HttpExceptionInterface) {
            return $error->getStatusCode();
        }
        if ($error instanceof \JsonException) {
            return 400;
        }
        if ($error instanceof \PDOException) {
            return match ((string)$error->getCode()) {
                '23503','23505','40001','40P01' => 409,
                '42501' => 403,
                '22P02','23502','23514' => 400,
                default => 503
            };
        }
        return 500;
    }
}
