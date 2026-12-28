<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class CivilDateString extends Constraint
{
    public bool $allowEmpty = false;
    public string $message = 'La fecha debe tener formato YYYY-MM-DD y ser una fecha civil válida entre 1900-01-01 y 9999-12-31.';

    public function __construct(
        bool $allowEmpty = false,
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
        $this->allowEmpty = $allowEmpty;
        if ($message !== null) {
            $this->message = $message;
        }
    }
}
