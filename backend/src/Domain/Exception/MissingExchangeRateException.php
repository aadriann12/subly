<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class MissingExchangeRateException extends \RuntimeException
{
    public function __construct(string $message = 'Falta una tasa de cambio válida para la divisa solicitada.')
    {
        parent::__construct($message);
    }
}
