<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class NoSensitiveNumbers extends Constraint
{
    public string $message = 'No introduzcas números de tarjeta, PAN ni bytes nulos en campos de texto.';
}
