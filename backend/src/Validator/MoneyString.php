<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class MoneyString extends Constraint
{
    public bool $allowEmpty = false;
    public ?string $maxValue = null;
    public string $message = 'El importe debe ser un texto decimal positivo con hasta 2 decimales (ej. "120.00").';

    public function __construct(
        bool $allowEmpty = false,
        ?string $maxValue = null,
        ?string $message = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
        $this->allowEmpty = $allowEmpty;
        $this->maxValue = $maxValue;
        if ($message !== null) {
            $this->message = $message;
        }
    }
}
