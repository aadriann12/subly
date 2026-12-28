<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class SafeTimeZone extends Constraint
{
    public string $message = 'La zona horaria IANA no es válida.';
}
