<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class OffsetsList extends Constraint
{
    public bool $allowEmpty = false;
    public bool $budgetThresholds = false;
    public string $message = 'La lista de días/umbrales debe ser números enteros separados por comas (máximo 16).';

    public function __construct(
        bool $allowEmpty = false,
        bool $budgetThresholds = false,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
        $this->allowEmpty = $allowEmpty;
        $this->budgetThresholds = $budgetThresholds;
    }
}
