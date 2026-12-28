<?php

declare(strict_types=1);

namespace App\Validator;

use App\Domain\Finance\CivilDate;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class CivilDateStringValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CivilDateString) {
            throw new UnexpectedTypeException($constraint, CivilDateString::class);
        }
        if ($value === null) {
            return;
        }
        if (!\is_string($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();

            return;
        }
        if ($value === '' && $constraint->allowEmpty) {
            return;
        }
        if (!CivilDate::isValid($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
