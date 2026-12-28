<?php

declare(strict_types=1);

namespace App\Validator;

use App\Domain\Finance\CivilDate;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class SafeTimeZoneValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SafeTimeZone) {
            throw new UnexpectedTypeException($constraint, SafeTimeZone::class);
        }
        if ($value === null) {
            return;
        }
        if (!\is_string($value) || !CivilDate::isValidTimeZone($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
